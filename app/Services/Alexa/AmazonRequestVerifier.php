<?php

namespace App\Services\Alexa;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Amazon's checks for a skill hosted on your own server: the signing
 * certificate must come from Amazon's bucket, be current, be issued to
 * echo-api.amazon.com and chain to a trusted root; the body must carry a
 * valid SHA-256 signature from it; and the request must be fresh.
 */
class AmazonRequestVerifier implements RequestVerifier
{
    public const MAX_AGE_SECONDS = 150;

    public function verify(Request $request): void
    {
        $url = (string) $request->header('SignatureCertChainUrl');
        $signature = base64_decode((string) $request->header('Signature-256'), true);

        if (! static::isAmazonCertUrl($url)) {
            throw new AlexaRequestRejected('The signing certificate is not from Amazon.');
        }

        if (! $signature) {
            throw new AlexaRequestRejected('The request is not signed.');
        }

        $leaf = $this->trustedLeaf($url);

        if (openssl_verify($request->getContent(), $signature, $leaf, OPENSSL_ALGO_SHA256) !== 1) {
            throw new AlexaRequestRejected('The signature does not match the request.');
        }

        $sent = $request->json('request.timestamp');
        if (! is_string($sent) || abs(CarbonImmutable::parse($sent)->diffInSeconds(now(), false)) > self::MAX_AGE_SECONDS) {
            throw new AlexaRequestRejected('The request is too old.');
        }

        $skills = config('services.alexa.skill_ids', []);
        $skill = $request->json('context.System.application.applicationId') ?? $request->json('session.application.applicationId');
        if ($skills && ! in_array($skill, $skills, true)) {
            throw new AlexaRequestRejected('The request is for another skill.');
        }
    }

    /** https://s3.amazonaws.com(:443)/echo.api/..., in any letter case for scheme and host. */
    public static function isAmazonCertUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! $parts || ! isset($parts['scheme'], $parts['host'], $parts['path'])) {
            return false;
        }

        if (strtolower($parts['scheme']) !== 'https' || strtolower($parts['host']) !== 's3.amazonaws.com') {
            return false;
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        return str_starts_with(static::normalizePath($parts['path']), '/echo.api/');
    }

    private static function normalizePath(string $path): string
    {
        $out = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($out);
            } elseif ($segment !== '.') {
                $out[] = $segment;
            }
        }

        return implode('/', $out);
    }

    /** The checked signing certificate, cached by URL while it is valid. */
    private function trustedLeaf(string $url): \OpenSSLCertificate
    {
        $chain = Cache::get($key = 'alexa-cert:'.hash('sha256', $url));

        if (! $chain) {
            $response = Http::timeout(5)->get($url);
            if (! $response->successful()) {
                throw new AlexaRequestRejected('Could not fetch the signing certificate.');
            }
            $chain = $response->body();
        }

        preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $chain, $pems);
        $pems = $pems[0];
        $leaf = $pems ? openssl_x509_read($pems[0]) : false;

        if (! $leaf) {
            throw new AlexaRequestRejected('The signing certificate could not be read.');
        }

        $info = openssl_x509_parse($leaf);
        $now = time();
        if ($now < $info['validFrom_time_t'] || $now > $info['validTo_time_t']) {
            throw new AlexaRequestRejected('The signing certificate is not current.');
        }

        $names = array_map('trim', explode(',', $info['extensions']['subjectAltName'] ?? ''));
        if (! in_array('DNS:echo-api.amazon.com', $names, true)) {
            throw new AlexaRequestRejected('The signing certificate is not Alexa\'s.');
        }

        if (! $this->chainsToTrustedRoot($leaf, array_slice($pems, 1))) {
            throw new AlexaRequestRejected('The signing certificate is not trusted.');
        }

        Cache::put($key, $chain, CarbonImmutable::createFromTimestamp($info['validTo_time_t']));

        return $leaf;
    }

    /** @param  list<string>  $intermediates */
    private function chainsToTrustedRoot(\OpenSSLCertificate $leaf, array $intermediates): bool
    {
        $untrusted = null;
        if ($intermediates) {
            $untrusted = tempnam(sys_get_temp_dir(), 'alexa');
            file_put_contents($untrusted, implode("\n", $intermediates));
        }

        try {
            $roots = config('services.alexa.ca_file')
                ? [config('services.alexa.ca_file')]
                : array_values(array_filter([
                    openssl_get_cert_locations()['default_cert_file'] ?? null,
                    openssl_get_cert_locations()['default_cert_dir'] ?? null,
                ], fn ($path) => $path && file_exists($path)));

            return openssl_x509_checkpurpose($leaf, X509_PURPOSE_ANY, $roots, $untrusted) === true;
        } finally {
            if ($untrusted) {
                @unlink($untrusted);
            }
        }
    }
}
