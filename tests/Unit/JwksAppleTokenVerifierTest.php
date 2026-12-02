<?php

namespace Tests\Unit;

use App\Auth\InvalidAppleToken;
use App\Auth\JwksAppleTokenVerifier;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JwksAppleTokenVerifierTest extends TestCase
{
    private \OpenSSLAsymmetricKey $key;

    protected function setUp(): void
    {
        parent::setUp();

        $this->key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = openssl_pkey_get_details($this->key);
        $b64 = fn (string $bin) => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');

        Http::fake([
            'appleid.apple.com/auth/keys' => Http::response(['keys' => [[
                'kty' => 'RSA', 'kid' => 'test-key', 'use' => 'sig', 'alg' => 'RS256',
                'n' => $b64($details['rsa']['n']), 'e' => $b64($details['rsa']['e']),
            ]]]),
        ]);
    }

    private function token(array $overrides = []): string
    {
        return JWT::encode(array_merge([
            'iss' => 'https://appleid.apple.com',
            'aud' => 'com.hayden.parsonage',
            'sub' => '001234.abcd',
            'email' => 'ryan@example.com',
            'iat' => time(),
            'exp' => time() + 600,
        ], $overrides), $this->key, 'RS256', 'test-key');
    }

    public function test_accepts_a_token_signed_by_apple_for_our_app(): void
    {
        $identity = (new JwksAppleTokenVerifier(['com.hayden.parsonage']))->verify($this->token());

        $this->assertSame('001234.abcd', $identity->sub);
        $this->assertSame('ryan@example.com', $identity->email);
    }

    public function test_rejects_a_token_for_another_app(): void
    {
        $this->expectException(InvalidAppleToken::class);

        (new JwksAppleTokenVerifier(['com.hayden.parsonage']))->verify($this->token(['aud' => 'com.someone.else']));
    }

    public function test_rejects_the_wrong_issuer(): void
    {
        $this->expectException(InvalidAppleToken::class);

        (new JwksAppleTokenVerifier(['com.hayden.parsonage']))->verify($this->token(['iss' => 'https://evil.example']));
    }

    public function test_rejects_an_expired_token(): void
    {
        $this->expectException(InvalidAppleToken::class);

        (new JwksAppleTokenVerifier(['com.hayden.parsonage']))->verify($this->token(['exp' => time() - 3600]));
    }

    public function test_rejects_a_token_signed_by_someone_else(): void
    {
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $forged = JWT::encode(['iss' => 'https://appleid.apple.com', 'aud' => 'com.hayden.parsonage', 'sub' => 'x', 'exp' => time() + 600], $other, 'RS256', 'test-key');

        $this->expectException(InvalidAppleToken::class);

        (new JwksAppleTokenVerifier(['com.hayden.parsonage']))->verify($forged);
    }

    public function test_refuses_everything_until_client_ids_are_configured(): void
    {
        $this->expectException(InvalidAppleToken::class);

        (new JwksAppleTokenVerifier([]))->verify($this->token());
    }
}
