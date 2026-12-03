<?php

namespace Tests\Feature;

use App\Auth\AppleIdentity;
use App\Auth\AppleTokenVerifier;
use App\Models\Invitation;
use App\Models\User;
use App\Services\HouseholdSetup;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PasswordSignInTest extends TestCase
{
    private const PASSWORD = 'correct horse battery';

    public function test_making_an_account_signs_you_in_and_sends_a_confirmation_email(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Amanda',
            'email' => 'Amanda@Example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'device_name' => 'Safari on Mac',
        ])->assertCreated()
            ->assertJsonPath('is_new', true)
            ->assertJsonPath('user.email', 'amanda@example.com')
            ->assertJsonPath('user.has_password', true)
            ->assertJsonPath('user.email_verified', false)
            ->assertJsonPath('user.two_factor_enabled', false);

        $this->withToken($response->json('token'))->getJson('/api/me')->assertOk()->assertJsonPath('name', 'Amanda');

        $user = User::firstWhere('email', 'amanda@example.com');
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_an_invite_code_joins_the_family_when_making_an_account(): void
    {
        Notification::fake();
        $ryan = User::factory()->create(['name' => 'Ryan']);
        $owner = app(HouseholdSetup::class)->create($ryan, 'The Haydens');
        $invite = Invitation::create([
            'household_id' => $owner->household_id,
            'code' => 'ABCD2345',
            'role' => 'adult',
            'invited_by_membership_id' => $owner->id,
            'expires_at' => now()->addDays(14),
        ]);

        $this->postJson('/api/auth/register', [
            'name' => 'Amanda',
            'email' => 'amanda@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'device_name' => 'iPhone',
            'invite_code' => 'abcd2345',
        ])->assertCreated()
            ->assertJsonPath('user.memberships.0.household.name', 'The Haydens')
            ->assertJsonPath('user.memberships.0.role', 'adult');

        $this->assertNotNull($invite->fresh()->accepted_at);
    }

    public function test_a_bad_invite_code_makes_no_account(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Amanda',
            'email' => 'amanda@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'device_name' => 'iPhone',
            'invite_code' => 'NOPE2345',
        ])->assertUnprocessable()->assertJsonValidationErrors('invite_code');

        $this->assertSame(0, User::count());
    }

    public function test_an_email_can_only_have_one_account_and_passwords_need_ten_characters(): void
    {
        User::factory()->create(['email' => 'ryan@example.com']);

        $this->postJson('/api/auth/register', [
            'name' => 'Ryan',
            'email' => 'ryan2@example.com',
            'password' => 'short',
            'password_confirmation' => 'short',
            'device_name' => 'iPhone',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);

        $this->postJson('/api/auth/register', [
            'name' => 'Ryan',
            'email' => 'RYAN@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'device_name' => 'iPhone',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_signing_in_with_email_and_password(): void
    {
        User::factory()->create(['email' => 'ryan@example.com', 'password' => self::PASSWORD]);

        $token = $this->postJson('/api/auth/login', [
            'email' => ' Ryan@Example.com ',
            'password' => self::PASSWORD,
            'device_name' => 'Chrome on Mac',
        ])->assertOk()->assertJsonPath('user.email', 'ryan@example.com')->json('token');

        $this->withToken($token)->getJson('/api/me')->assertOk();
    }

    public function test_a_wrong_password_and_an_apple_only_account_get_the_same_answer(): void
    {
        User::factory()->create(['email' => 'ryan@example.com', 'password' => self::PASSWORD]);
        User::factory()->create(['email' => 'amanda@example.com', 'password' => null]);

        foreach ([['ryan@example.com', 'wrong password'], ['amanda@example.com', 'anything at all'], ['nobody@example.com', 'x']] as [$email, $password]) {
            $this->postJson('/api/auth/login', ['email' => $email, 'password' => $password, 'device_name' => 'x'])
                ->assertUnprocessable()
                ->assertJsonPath('errors.email.0', 'That email and password don’t match an account.');
        }
    }

    public function test_sign_in_is_rate_limited(): void
    {
        User::factory()->create(['email' => 'ryan@example.com', 'password' => self::PASSWORD]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'ryan@example.com', 'password' => 'guess '.$i, 'device_name' => 'x'])->assertUnprocessable();
        }

        $this->postJson('/api/auth/login', ['email' => 'ryan@example.com', 'password' => self::PASSWORD, 'device_name' => 'x'])
            ->assertTooManyRequests();
    }

    public function test_an_apple_account_can_add_a_password_and_then_sign_in_with_it(): void
    {
        $ryan = User::factory()->create(['email' => 'ryan@example.com', 'password' => null, 'apple_sub' => 'apple-1']);
        Sanctum::actingAs($ryan);

        $this->getJson('/api/me')->assertJsonPath('has_password', false)->assertJsonPath('has_apple', true);

        $this->putJson('/api/account/password', ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('user.has_password', true);

        $this->postJson('/api/auth/login', ['email' => 'ryan@example.com', 'password' => self::PASSWORD, 'device_name' => 'x'])
            ->assertOk()
            ->assertJsonStructure(['token']);
    }

    public function test_changing_a_password_needs_the_current_one_and_signs_out_other_devices(): void
    {
        $ryan = User::factory()->create(['email' => 'ryan@example.com', 'password' => self::PASSWORD]);
        $phone = $ryan->createToken('iPhone')->plainTextToken;
        $web = $ryan->createToken('web')->plainTextToken;

        $this->withToken($web)->putJson('/api/account/password', [
            'current_password' => 'not it',
            'password' => 'a brand new password',
            'password_confirmation' => 'a brand new password',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->withToken($web)->putJson('/api/account/password', [
            'current_password' => self::PASSWORD,
            'password' => 'a brand new password',
            'password_confirmation' => 'a brand new password',
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($phone)->getJson('/api/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($web)->getJson('/api/me')->assertOk();
    }

    public function test_changing_your_email_needs_your_password_and_a_new_confirmation(): void
    {
        Notification::fake();
        $ryan = User::factory()->create(['email' => 'ryan@example.com', 'password' => self::PASSWORD]);
        Sanctum::actingAs($ryan);

        $this->patchJson('/api/account', ['email' => 'pastor@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->patchJson('/api/account', ['email' => 'pastor@example.com', 'current_password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('email', 'pastor@example.com')
            ->assertJsonPath('email_verified', false);

        Notification::assertSentTo($ryan, VerifyEmail::class);
    }

    public function test_the_emailed_link_confirms_the_address(): void
    {
        Notification::fake();
        $this->postJson('/api/auth/register', [
            'name' => 'Amanda',
            'email' => 'amanda@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'device_name' => 'iPhone',
        ])->assertCreated();

        $user = User::firstWhere('email', 'amanda@example.com');
        $url = null;
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $n) use ($user, &$url) {
            $url = $n->toMail($user)->actionUrl;

            return true;
        });

        $this->get($url.'x')->assertForbidden();
        $this->get($url)->assertRedirect('/app/email-verified');
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_resetting_a_password_by_email(): void
    {
        Notification::fake();
        $ryan = User::factory()->unverified()->create(['email' => 'ryan@example.com', 'password' => self::PASSWORD]);
        $oldToken = $ryan->createToken('iPhone')->plainTextToken;

        $this->postJson('/api/auth/forgot-password', ['email' => 'RYAN@example.com'])->assertOk();
        $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@example.com'])
            ->assertOk()
            ->assertJsonPath('message', 'If there’s an account with that email, a reset link is on its way.');

        $token = null;
        Notification::assertSentTo($ryan, ResetPassword::class, function (ResetPassword $n) use ($ryan, &$token) {
            $token = $n->token;
            $this->assertStringStartsWith(config('app.url').'/app/reset-password?token=', $n->toMail($ryan)->actionUrl);

            return true;
        });

        $this->postJson('/api/auth/reset-password', [
            'token' => 'not the token',
            'email' => 'ryan@example.com',
            'password' => 'a brand new password',
            'password_confirmation' => 'a brand new password',
        ])->assertUnprocessable()->assertJsonValidationErrors('token');

        $this->postJson('/api/auth/reset-password', [
            'token' => $token,
            'email' => 'ryan@example.com',
            'password' => 'a brand new password',
            'password_confirmation' => 'a brand new password',
        ])->assertOk();

        $this->assertNotNull($ryan->fresh()->email_verified_at);
        $this->withToken($oldToken)->getJson('/api/me')->assertUnauthorized();

        $this->postJson('/api/auth/login', ['email' => 'ryan@example.com', 'password' => 'a brand new password', 'device_name' => 'x'])->assertOk();
    }

    public function test_apple_sign_in_does_not_join_an_account_whose_email_is_unconfirmed(): void
    {
        $this->app->bind(AppleTokenVerifier::class, fn () => new class implements AppleTokenVerifier
        {
            public function verify(string $identityToken): AppleIdentity
            {
                return new AppleIdentity('apple-amanda', 'amanda@example.com');
            }
        });

        // Someone signs up with Amanda's address but never confirms it.
        $squatter = User::factory()->unverified()->create(['email' => 'amanda@example.com', 'password' => self::PASSWORD]);

        $response = $this->postJson('/api/auth/apple', ['identity_token' => 'x', 'name' => 'Amanda', 'device_name' => 'iPhone'])
            ->assertCreated();

        $this->assertNotSame($squatter->id, $response->json('user.id'));
        $this->assertNull($squatter->fresh()->apple_sub);
    }

    protected function tearDown(): void
    {
        RateLimiter::clear('ryan@example.com|127.0.0.1');
        parent::tearDown();
    }
}
