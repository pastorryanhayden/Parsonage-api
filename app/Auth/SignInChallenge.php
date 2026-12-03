<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The step between a correct password and the authenticator code. The app
 * gets a random challenge (not an API token) that lasts five minutes and
 * allows five wrong codes before it's thrown away.
 */
class SignInChallenge
{
    public const TTL_SECONDS = 300;

    public const MAX_ATTEMPTS = 5;

    public function start(User $user, string $deviceName): string
    {
        $challenge = Str::random(64);

        Cache::put($this->key($challenge), [
            'user_id' => $user->id,
            'device_name' => $deviceName,
            'attempts' => 0,
            'expires_at' => now()->addSeconds(self::TTL_SECONDS)->getTimestamp(),
        ], self::TTL_SECONDS);

        return $challenge;
    }

    /** @return array{user: User, device_name: string}|null */
    public function find(string $challenge): ?array
    {
        $data = Cache::get($this->key($challenge));
        $user = $data ? User::find($data['user_id']) : null;

        if (! $user || ! $user->hasTwoFactor()) {
            return null;
        }

        return ['user' => $user, 'device_name' => $data['device_name']];
    }

    /** Count a wrong code. Returns false once the challenge is used up. */
    public function failed(string $challenge): bool
    {
        $key = $this->key($challenge);
        $data = Cache::get($key);

        if (! $data || ++$data['attempts'] >= self::MAX_ATTEMPTS) {
            Cache::forget($key);

            return false;
        }

        // Keep the original expiry: wrong codes don't buy more time.
        Cache::put($key, $data, max(1, $data['expires_at'] - now()->getTimestamp()));

        return true;
    }

    public function forget(string $challenge): void
    {
        Cache::forget($this->key($challenge));
    }

    private function key(string $challenge): string
    {
        return 'sign-in-challenge:'.hash('sha256', $challenge);
    }
}
