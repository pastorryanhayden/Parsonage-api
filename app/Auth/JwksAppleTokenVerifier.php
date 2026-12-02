<?php

namespace App\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Checks an identity token against Apple's published signing keys,
 * then checks issuer, audience (our app's bundle IDs) and expiry.
 */
class JwksAppleTokenVerifier implements AppleTokenVerifier
{
    private const ISSUER = 'https://appleid.apple.com';

    private const KEYS_URL = 'https://appleid.apple.com/auth/keys';

    /** @param  list<string>  $clientIds  bundle IDs / service IDs allowed as audience */
    public function __construct(private array $clientIds) {}

    public function verify(string $identityToken): AppleIdentity
    {
        if ($this->clientIds === []) {
            throw new InvalidAppleToken('APPLE_CLIENT_IDS is not configured.');
        }

        try {
            $claims = JWT::decode($identityToken, JWK::parseKeySet($this->keys()));
        } catch (Throwable $e) {
            // Apple rotates keys; refetch once before giving up.
            Cache::forget('apple-jwks');

            try {
                $claims = JWT::decode($identityToken, JWK::parseKeySet($this->keys()));
            } catch (Throwable) {
                throw new InvalidAppleToken('Identity token could not be verified.', previous: $e);
            }
        }

        if (($claims->iss ?? null) !== self::ISSUER) {
            throw new InvalidAppleToken('Identity token has the wrong issuer.');
        }

        $audiences = (array) ($claims->aud ?? []);
        if (array_intersect($audiences, $this->clientIds) === []) {
            throw new InvalidAppleToken('Identity token was not issued for this app.');
        }

        if (empty($claims->sub)) {
            throw new InvalidAppleToken('Identity token has no subject.');
        }

        return new AppleIdentity((string) $claims->sub, isset($claims->email) ? (string) $claims->email : null);
    }

    /** @return array<string, mixed> */
    private function keys(): array
    {
        return Cache::remember('apple-jwks', now()->addDay(), fn () => Http::timeout(10)
            ->get(self::KEYS_URL)
            ->throw()
            ->json());
    }
}
