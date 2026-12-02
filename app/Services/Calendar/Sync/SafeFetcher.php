<?php

namespace App\Services\Calendar\Sync;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Fetches an outside calendar link without letting it reach the server's own
 * network: https (or webcal) only, public addresses only, checked again on
 * every redirect, and the connection pinned to the address that was checked.
 */
class SafeFetcher
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const MAX_REDIRECTS = 3;

    public function __construct(private HostResolver $resolver) {}

    /** webcal:// links are https underneath. */
    public static function normalize(string $url): string
    {
        $url = trim($url);

        return preg_match('#^webcals?://#i', $url) ? preg_replace('#^webcals?://#i', 'https://', $url) : $url;
    }

    public function get(string $url): string
    {
        $url = self::normalize($url);

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$host, $port, $ip] = $this->check($url);

            $pin = str_contains($ip, ':') ? "[{$ip}]" : $ip;

            try {
                $response = Http::timeout(20)
                    ->connectTimeout(10)
                    ->withHeaders(['Accept' => 'text/calendar, */*;q=0.5', 'User-Agent' => 'Parsonage calendar sync'])
                    ->withOptions([
                        'allow_redirects' => false,
                        'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$pin}"]],
                    ])
                    ->get($url);
            } catch (ConnectionException) {
                throw new CalendarSyncFailed("Couldn't reach {$host}.");
            }

            if ($response->redirect()) {
                $location = $response->header('Location');
                if (! $location) {
                    throw new CalendarSyncFailed("{$host} sent a redirect with nowhere to go.");
                }
                $url = $this->resolveRelative($url, $location);

                continue;
            }

            if (! $response->successful()) {
                throw new CalendarSyncFailed("{$host} answered with an error ({$response->status()}).");
            }

            $body = $response->body();
            if (strlen($body) > self::MAX_BYTES) {
                throw new CalendarSyncFailed('That calendar is too big to sync (over 5 MB).');
            }

            return $body;
        }

        throw new CalendarSyncFailed('That link redirects too many times.');
    }

    /** @return array{0: string, 1: int, 2: string} host, port and the checked address to connect to */
    public function check(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(trim($parts['host'] ?? '', '[]'));

        if ($scheme !== 'https' || $host === '') {
            throw new CalendarSyncFailed('Use the calendar\'s https:// or webcal:// link.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new CalendarSyncFailed('Calendar links with a username or password in them aren\'t supported.');
        }

        $port = (int) ($parts['port'] ?? 443);

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolver->resolve($host);
        if ($ips === []) {
            throw new CalendarSyncFailed("Couldn't find {$host}.");
        }

        foreach ($ips as $ip) {
            if (! self::isPublic($ip)) {
                throw new CalendarSyncFailed('That link points to a private network address.');
            }
        }

        return [$host, $port, $ips[0]];
    }

    public static function isPublic(string $ip): bool
    {
        // An IPv4 address written as IPv6 (::ffff:10.0.0.1) is judged as IPv4.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
            $ip = $m[1];
        }

        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE,
        ) !== false;
    }

    private function resolveRelative(string $base, string $location): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location)) {
            return self::normalize($location);
        }

        $parts = parse_url($base);
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($location, '//')) {
            return $parts['scheme'].':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        $dir = rtrim(dirname($parts['path'] ?? '/'), '/');

        return $origin.$dir.'/'.$location;
    }
}
