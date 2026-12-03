<?php

namespace Tests\Feature;

use App\Auth\AppleIdentity;
use App\Auth\AppleTokenVerifier;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    private const PASSWORD = 'correct horse battery';

    private Google2FA $google2fa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->google2fa = new Google2FA;
    }

    /** A code for the current 30 seconds, or `$ahead` steps later (still inside the allowed drift). */
    private function code(string $secret, int $ahead = 0): string
    {
        return $this->google2fa->oathTotp($secret, $this->google2fa->getTimestamp() + $ahead);
    }

    /** @return array{0: User, 1: string, 2: list<string>} the user, secret and recovery codes */
    private function turnOn(): array
    {
        $user = User::factory()->create(['email' => 'ryan@example.com', 'password' => self::PASSWORD]);
        Sanctum::actingAs($user);

        $setup = $this->postJson('/api/account/two-factor', ['current_password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonStructure(['secret', 'otpauth_url', 'qr_svg']);

        $secret = $setup->json('secret');
        $this->assertStringStartsWith('otpauth://totp/Parsonage:ryan%40example.com?', $setup->json('otpauth_url'));
        $this->assertStringContainsString('<svg', $setup->json('qr_svg'));

        $codes = $this->postJson('/api/account/two-factor/confirm', ['code' => $this->code($secret)])
            ->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonCount(8, 'recovery_codes')
            ->json('recovery_codes');

        $this->app['auth']->forgetGuards();

        return [$user->fresh(), $secret, $codes];
    }

    public function test_setup_needs_your_password_and_a_working_code(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        Sanctum::actingAs($user);

        $this->postJson('/api/account/two-factor', ['current_password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $secret = $this->postJson('/api/account/two-factor', ['current_password' => self::PASSWORD])->json('secret');

        $this->postJson('/api/account/two-factor/confirm', ['code' => '000000'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');

        // Until a code is confirmed, signing in still needs only the password.
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->getJson('/api/account/two-factor')->assertJsonPath('enabled', false);

        $this->postJson('/api/account/two-factor/confirm', ['code' => $this->code($secret)])->assertOk();
        $this->getJson('/api/account/two-factor')->assertJsonPath('enabled', true)->assertJsonPath('recovery_codes_left', 8);
        $this->getJson('/api/me')->assertJsonPath('two_factor_enabled', true);
    }

    public function test_an_apple_only_account_adds_a_password_before_two_factor(): void
    {
        Sanctum::actingAs(User::factory()->create(['password' => null, 'apple_sub' => 'a']));

        $this->postJson('/api/account/two-factor', ['current_password' => 'anything'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_the_secret_and_recovery_codes_are_not_stored_in_plain_text(): void
    {
        [$user, $secret, $codes] = $this->turnOn();

        $row = (array) \DB::table('users')->find($user->id);
        $this->assertStringNotContainsString($secret, $row['two_factor_secret']);
        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, $row['two_factor_recovery_codes']);
        }
        $this->assertNotContains(hash('sha256', str_replace('-', '', $codes[0])), $codes);
        $this->assertSame(hash('sha256', str_replace('-', '', $codes[0])), $user->two_factor_recovery_codes[0]);
    }

    public function test_signing_in_with_two_factor_takes_a_code_after_the_password(): void
    {
        [, $secret] = $this->turnOn();

        $first = $this->postJson('/api/auth/login', ['email' => 'ryan@example.com', 'password' => self::PASSWORD, 'device_name' => 'Safari'])
            ->assertOk()
            ->assertJsonPath('two_factor', true)
            ->assertJsonMissingPath('token');

        $challenge = $first->json('challenge');

        $this->postJson('/api/auth/two-factor', ['challenge' => $challenge, 'code' => '123456'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');

        // The code from setup was already used, so the next one is needed.
        $token = $this->postJson('/api/auth/two-factor', ['challenge' => $challenge, 'code' => $this->code($secret, 1)])
            ->assertOk()
            ->assertJsonPath('user.email', 'ryan@example.com')
            ->json('token');

        $this->withToken($token)->getJson('/api/me')->assertOk();

        // A challenge works once.
        $this->postJson('/api/auth/two-factor', ['challenge' => $challenge, 'code' => $this->code($secret, 1)])
            ->assertUnprocessable()->assertJsonValidationErrors('challenge');
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        [, $secret] = $this->turnOn();

        $challenge = fn () => $this->postJson('/api/auth/login', ['email' => 'ryan@example.com', 'password' => self::PASSWORD, 'device_name' => 'x'])->json('challenge');

        $this->postJson('/api/auth/two-factor', ['challenge' => $challenge(), 'code' => $this->code($secret)])
            ->assertUnprocessable();

        $code = $this->code($secret, 1);
        $this->postJson('/api/auth/two-factor', ['challenge' => $challenge(), 'code' => $code])->assertOk();
        $this->postJson('/api/auth/two-factor', ['challenge' => $challenge(), 'code' => $code])->assertUnprocessable();
    }

    public function test_five_wrong_codes_end_the_challenge(): void
    {
        [, $secret] = $this->turnOn();

        $challenge = $this->postJson('/api/auth/login', ['email' => 'ryan@example.com', 'password' => self::PASSWORD, 'device_name' => 'x'])->json('challenge');

        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/auth/two-factor', ['challenge' => $challenge, 'code' => '00000'.$i])
                ->assertJsonPath('errors.code.0', 'That code didn’t work. Try the newest one.');
        }
        $this->postJson('/api/auth/two-factor', ['challenge' => $challenge, 'code' => '000009'])
            ->assertJsonPath('errors.code.0', 'Too many wrong codes. Enter your email and password again.');

        $this->postJson('/api/auth/two-factor', ['challenge' => $challenge, 'code' => $this->code($secret, 1)])
            ->assertUnprocessable()->assertJsonValidationErrors('challenge');
    }

    public function test_a_recovery_code_signs_you_in_once(): void
    {
        [, , $codes] = $this->turnOn();

        $challenge = fn () => $this->postJson('/api/auth/login', ['email' => 'ryan@example.com', 'password' => self::PASSWORD, 'device_name' => 'x'])->json('challenge');

        $this->postJson('/api/auth/two-factor', ['challenge' => $challenge(), 'recovery_code' => strtoupper($codes[2])])
            ->assertOk()
            ->assertJsonPath('recovery_codes_left', 7)
            ->assertJsonStructure(['token']);

        $this->postJson('/api/auth/two-factor', ['challenge' => $challenge(), 'recovery_code' => $codes[2]])
            ->assertUnprocessable()->assertJsonValidationErrors('recovery_code');
    }

    public function test_new_recovery_codes_replace_the_old_ones(): void
    {
        [$user, , $old] = $this->turnOn();
        Sanctum::actingAs($user);

        $new = $this->postJson('/api/account/two-factor/recovery-codes', ['current_password' => self::PASSWORD])
            ->assertOk()->json('recovery_codes');

        $this->assertCount(8, $new);
        $this->assertEmpty(array_intersect($old, $new));

        $challenge = $this->postJson('/api/auth/login', ['email' => 'ryan@example.com', 'password' => self::PASSWORD, 'device_name' => 'x'])->json('challenge');
        $this->postJson('/api/auth/two-factor', ['challenge' => $challenge, 'recovery_code' => $old[0]])->assertUnprocessable();
        $this->postJson('/api/auth/two-factor', ['challenge' => $challenge, 'recovery_code' => $new[0]])->assertOk();
    }

    public function test_turning_two_factor_off_needs_your_password_and_a_code(): void
    {
        [$user, $secret] = $this->turnOn();
        Sanctum::actingAs($user);

        $this->deleteJson('/api/account/two-factor', ['current_password' => self::PASSWORD, 'code' => '000000'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->deleteJson('/api/account/two-factor', ['current_password' => self::PASSWORD, 'code' => $this->code($secret, 1)])
            ->assertOk()->assertJsonPath('enabled', false);

        $this->postJson('/api/auth/login', ['email' => 'ryan@example.com', 'password' => self::PASSWORD, 'device_name' => 'x'])
            ->assertOk()->assertJsonStructure(['token']);
    }

    public function test_apple_sign_in_is_not_asked_for_a_code(): void
    {
        // Apple accounts have Apple's own two-factor; ours guards the password.
        [$user] = $this->turnOn();
        $user->forceFill(['apple_sub' => 'apple-1'])->save();

        $this->app->bind(AppleTokenVerifier::class, fn () => new class implements AppleTokenVerifier
        {
            public function verify(string $identityToken): AppleIdentity
            {
                return new AppleIdentity('apple-1', 'ryan@example.com');
            }
        });

        $this->postJson('/api/auth/apple', ['identity_token' => 'x', 'device_name' => 'iPhone'])
            ->assertOk()->assertJsonStructure(['token']);
    }
}
