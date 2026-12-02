<?php

namespace Tests\Feature;

use App\Auth\AppleIdentity;
use App\Auth\AppleTokenVerifier;
use App\Auth\InvalidAppleToken;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class AuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tokens look like "good:<sub>:<email>"; anything else fails.
        $this->app->bind(AppleTokenVerifier::class, fn () => new class implements AppleTokenVerifier
        {
            public function verify(string $identityToken): AppleIdentity
            {
                $parts = explode(':', $identityToken);
                if ($parts[0] !== 'good') {
                    throw new InvalidAppleToken('bad');
                }

                return new AppleIdentity($parts[1], $parts[2] ?? null);
            }
        });
    }

    public function test_sign_in_with_apple_creates_an_account_and_returns_a_token(): void
    {
        $response = $this->postJson('/api/auth/apple', [
            'identity_token' => 'good:apple-123:ryan@example.com',
            'name' => 'Ryan',
            'device_name' => 'Ryan’s iPhone',
        ]);

        $response->assertCreated()
            ->assertJsonPath('is_new', true)
            ->assertJsonPath('user.name', 'Ryan')
            ->assertJsonPath('user.memberships', []);

        $token = $response->json('token');
        $this->assertNotEmpty($token);

        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('email', 'ryan@example.com');
    }

    public function test_signing_in_again_finds_the_same_account(): void
    {
        $payload = ['identity_token' => 'good:apple-123:ryan@example.com', 'name' => 'Ryan', 'device_name' => 'iPhone'];

        $this->postJson('/api/auth/apple', $payload)->assertCreated();
        // Apple only sends the name the first time.
        $this->postJson('/api/auth/apple', ['name' => null] + $payload)
            ->assertOk()
            ->assertJsonPath('is_new', false)
            ->assertJsonPath('user.name', 'Ryan');

        $this->assertSame(1, User::count());
    }

    public function test_an_account_made_by_email_is_linked_on_first_apple_sign_in(): void
    {
        $existing = User::factory()->create(['email' => 'amanda@example.com', 'name' => 'Amanda']);

        $this->postJson('/api/auth/apple', ['identity_token' => 'good:apple-999:amanda@example.com', 'device_name' => 'iPhone'])
            ->assertOk()
            ->assertJsonPath('user.id', $existing->id);

        $this->assertSame('apple-999', $existing->fresh()->apple_sub);
    }

    public function test_a_bad_apple_token_is_refused(): void
    {
        $this->postJson('/api/auth/apple', ['identity_token' => 'forged', 'device_name' => 'iPhone'])
            ->assertUnauthorized();

        $this->assertSame(0, User::count());
    }

    public function test_api_needs_a_token(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
        $this->getJson('/api/meal-plan')->assertUnauthorized();
    }

    public function test_logout_revokes_the_token(): void
    {
        $token = $this->postJson('/api/auth/apple', ['identity_token' => 'good:a:b@example.com', 'device_name' => 'iPhone'])
            ->assertCreated()
            ->assertJsonPath('user.name', 'b')
            ->json('token');

        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_dev_token_command_prints_a_working_token(): void
    {
        Artisan::call('parsonage:token', ['email' => 'ryan@example.com', '--name' => 'Ryan']);
        $token = trim(Artisan::output());

        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('name', 'Ryan');
    }
}
