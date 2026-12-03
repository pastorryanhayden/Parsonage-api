<?php

namespace Tests\Feature;

use App\Services\Alexa\AlexaRequestRejected;
use App\Services\Alexa\AmazonRequestVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AlexaRequestVerifierTest extends TestCase
{
    private const CERT_URL = 'https://s3.amazonaws.com/echo.api/echo-api-cert-12.pem';

    private string $dir;

    private string $config;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/alexa-test-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->config = $this->dir.'/openssl.cnf';
        file_put_contents($this->config, <<<'CNF'
            [req]
            distinguished_name = dn
            [dn]
            [ca]
            basicConstraints = critical, CA:TRUE
            keyUsage = critical, keyCertSign, cRLSign
            subjectKeyIdentifier = hash
            [alexa]
            basicConstraints = CA:FALSE
            keyUsage = digitalSignature
            subjectAltName = DNS:echo-api.amazon.com
            [other]
            basicConstraints = CA:FALSE
            keyUsage = digitalSignature
            subjectAltName = DNS:example.com
            CNF);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*'));
        rmdir($this->dir);

        parent::tearDown();
    }

    /** @return array{0: \OpenSSLAsymmetricKey, 1: \OpenSSLCertificate} */
    private function authority(string $name): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => $name], $key, ['config' => $this->config]);

        return [$key, openssl_csr_sign($csr, null, $key, 30, ['config' => $this->config, 'x509_extensions' => 'ca', 'digest_alg' => 'sha256'])];
    }

    /** @return array{0: \OpenSSLAsymmetricKey, 1: string} the signing key and the PEM chain Amazon would serve */
    private function signer(string $extensions = 'alexa', bool $trusted = true): array
    {
        [$caKey, $caCert] = $this->authority('Test Root');
        openssl_x509_export_to_file($caCert, $caFile = $this->dir.'/ca.pem');
        config(['services.alexa.ca_file' => $caFile]);

        if (! $trusted) {
            [$caKey, $caCert] = $this->authority('Someone Else');
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => 'echo-api.amazon.com'], $key, ['config' => $this->config]);
        $cert = openssl_csr_sign($csr, $caCert, $caKey, 30, ['config' => $this->config, 'x509_extensions' => $extensions, 'digest_alg' => 'sha256']);

        openssl_x509_export($cert, $pem);

        return [$key, $pem];
    }

    private function request(\OpenSSLAsymmetricKey $key, array $overrides = [], ?string $body = null, string $url = self::CERT_URL): Request
    {
        $json = json_encode(array_replace_recursive([
            'version' => '1.0',
            'context' => ['System' => ['application' => ['applicationId' => 'amzn1.ask.skill.ours']]],
            'request' => ['type' => 'LaunchRequest', 'requestId' => 'r1', 'timestamp' => now()->toIso8601ZuluString()],
        ], $overrides));

        openssl_sign($json, $signature, $key, OPENSSL_ALGO_SHA256);

        return Request::create('/api/alexa/x', 'POST', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_SIGNATURECERTCHAINURL' => $url,
            'HTTP_SIGNATURE_256' => base64_encode($signature),
        ], content: $body ?? $json);
    }

    private function assertRejected(Request $request, string $because): void
    {
        try {
            app(AmazonRequestVerifier::class)->verify($request);
            $this->fail('The request should have been turned away.');
        } catch (AlexaRequestRejected $e) {
            $this->assertStringContainsString($because, $e->getMessage());
        }
    }

    public function test_a_request_signed_by_alexa_passes(): void
    {
        [$key, $pem] = $this->signer();
        Http::fake([self::CERT_URL => Http::response($pem)]);
        config(['services.alexa.skill_ids' => ['amzn1.ask.skill.ours']]);

        app(AmazonRequestVerifier::class)->verify($this->request($key));
        app(AmazonRequestVerifier::class)->verify($this->request($key));

        Http::assertSentCount(1); // the certificate is cached
    }

    public function test_a_changed_body_fails(): void
    {
        [$key, $pem] = $this->signer();
        Http::fake([self::CERT_URL => Http::response($pem)]);

        $this->assertRejected($this->request($key, body: '{"version":"1.0","request":{"type":"LaunchRequest"}}'), 'signature does not match');
    }

    public function test_an_old_request_fails(): void
    {
        [$key, $pem] = $this->signer();
        Http::fake([self::CERT_URL => Http::response($pem)]);

        $this->assertRejected($this->request($key, ['request' => ['timestamp' => now()->subMinutes(5)->toIso8601ZuluString()]]), 'too old');
    }

    public function test_another_skill_fails_when_skill_ids_are_set(): void
    {
        [$key, $pem] = $this->signer();
        Http::fake([self::CERT_URL => Http::response($pem)]);
        config(['services.alexa.skill_ids' => ['amzn1.ask.skill.someone-else']]);

        $this->assertRejected($this->request($key), 'another skill');
    }

    public function test_a_certificate_not_issued_to_alexa_fails(): void
    {
        [$key, $pem] = $this->signer('other');
        Http::fake([self::CERT_URL => Http::response($pem)]);

        $this->assertRejected($this->request($key), "not Alexa's");
    }

    public function test_an_untrusted_certificate_fails(): void
    {
        [$key, $pem] = $this->signer(trusted: false);
        Http::fake([self::CERT_URL => Http::response($pem)]);

        $this->assertRejected($this->request($key), 'not trusted');
    }

    public function test_a_certificate_from_elsewhere_is_never_fetched(): void
    {
        [$key] = $this->signer();
        Http::fake();

        $this->assertRejected($this->request($key, url: 'https://evil.example.com/echo.api/cert.pem'), 'not from Amazon');
        Http::assertNothingSent();
    }

    public function test_the_endpoint_turns_away_unsigned_requests(): void
    {
        $this->postJson('/api/alexa/'.str_repeat('a', 48), ['version' => '1.0', 'request' => ['type' => 'LaunchRequest']])
            ->assertStatus(400)
            ->assertJsonPath('message', 'This request is not from Alexa.');
    }

    public static function certUrls(): array
    {
        return [
            ['https://s3.amazonaws.com/echo.api/echo-api-cert.pem', true],
            ['https://s3.amazonaws.com:443/echo.api/echo-api-cert.pem', true],
            ['https://s3.amazonaws.com/echo.api/../echo.api/echo-api-cert.pem', true],
            ['HTTPS://S3.AMAZONAWS.COM/echo.api/echo-api-cert.pem', true],
            ['http://s3.amazonaws.com/echo.api/echo-api-cert.pem', false],
            ['https://notamazon.com/echo.api/echo-api-cert.pem', false],
            ['https://s3.amazonaws.com/EcHo.aPi/echo-api-cert.pem', false],
            ['https://s3.amazonaws.com/invalid.path/echo-api-cert.pem', false],
            ['https://s3.amazonaws.com:563/echo.api/echo-api-cert.pem', false],
            ['https://s3.amazonaws.com/echo.api/../evil/cert.pem', false],
            ['https://user@s3.amazonaws.com/echo.api/cert.pem', false],
            ['', false],
        ];
    }

    #[DataProvider('certUrls')]
    public function test_only_amazons_certificate_bucket_is_accepted(string $url, bool $ok): void
    {
        $this->assertSame($ok, AmazonRequestVerifier::isAmazonCertUrl($url));
    }
}
