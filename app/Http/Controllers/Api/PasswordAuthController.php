<?php

namespace App\Http\Controllers\Api;

use App\Auth\SignInChallenge;
use App\Auth\TwoFactor;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\JoinFamily;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Email and password sign-in, alongside Sign in with Apple. Everything hands
 * out the same Sanctum API token the iPhone app and web app already use.
 */
class PasswordAuthController extends ApiController
{
    /**
     * Sign in with email and password. With two-factor on, the answer is a
     * short-lived challenge instead of a token; send it with a code to
     * /auth/two-factor.
     */
    public function login(Request $request, SignInChallenge $challenges): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $user = $this->findByEmail($data['email']);

        if ($user?->hasPassword()) {
            $ok = Hash::check($data['password'], $user->password);
        } else {
            // Check a hash anyway, so how long this takes doesn't tell whether there's an account.
            Hash::check($data['password'], self::dummyHash());
            $ok = false;
        }

        if (! $ok) {
            throw ValidationException::withMessages([
                'email' => 'That email and password don’t match an account.',
            ]);
        }

        if ($user->hasTwoFactor()) {
            return response()->json([
                'two_factor' => true,
                'challenge' => $challenges->start($user, $data['device_name']),
                'expires_in' => SignInChallenge::TTL_SECONDS,
            ]);
        }

        return $this->signedIn($user, $data['device_name']);
    }

    /** The second step: a 6-digit code from the authenticator app, or a recovery code. */
    public function twoFactor(Request $request, SignInChallenge $challenges, TwoFactor $twoFactor): JsonResponse
    {
        $data = $request->validate([
            'challenge' => ['required', 'string', 'max:128'],
            'code' => ['required_without:recovery_code', 'nullable', 'string', 'max:20'],
            'recovery_code' => ['required_without:code', 'nullable', 'string', 'max:32'],
        ]);

        $pending = $challenges->find($data['challenge']);

        if (! $pending) {
            throw ValidationException::withMessages([
                'challenge' => 'That sign-in timed out. Enter your email and password again.',
            ]);
        }

        $user = $pending['user'];
        $usedRecovery = empty($data['code']);

        $ok = $usedRecovery
            ? $twoFactor->useRecoveryCode($user, $data['recovery_code'])
            : $twoFactor->verify($user, $data['code']);

        if (! $ok) {
            $field = $usedRecovery ? 'recovery_code' : 'code';
            $message = $challenges->failed($data['challenge'])
                ? ($usedRecovery ? 'That recovery code didn’t work.' : 'That code didn’t work. Try the newest one.')
                : 'Too many wrong codes. Enter your email and password again.';

            throw ValidationException::withMessages([$field => $message]);
        }

        $challenges->forget($data['challenge']);

        return $this->signedIn($user, $pending['device_name'], $usedRecovery ? [
            'recovery_codes_left' => $twoFactor->recoveryCodesLeft($user),
        ] : []);
    }

    /**
     * Make an account with email and password. With an invite code, join that
     * family in the same step.
     */
    public function register(Request $request, JoinFamily $families): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
            'device_name' => ['required', 'string', 'max:100'],
            'invite_code' => ['nullable', 'string', 'max:20'],
        ]);

        $email = Str::lower(trim($data['email']));

        if ($this->findByEmail($email)) {
            throw ValidationException::withMessages([
                'email' => 'There’s already an account with that email. Sign in, or reset your password.',
            ]);
        }

        $invitation = null;
        if (! empty($data['invite_code'])) {
            $invitation = $families->findOpen($data['invite_code']);
            if (! $invitation) {
                throw ValidationException::withMessages(['invite_code' => 'That invite code isn’t valid anymore.']);
            }
        }

        $user = DB::transaction(function () use ($data, $email, $invitation, $families) {
            $user = User::create([
                'name' => trim($data['name']),
                'email' => $email,
                'password' => $data['password'],
            ]);

            if ($invitation) {
                $families->join($invitation, $user);
            }

            return $user;
        });

        $this->sendVerification($user);

        return $this->signedIn($user, $data['device_name'], ['is_new' => true], 201);
    }

    /** Email a reset link. The answer is the same whether or not there's an account. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        $user = $this->findByEmail($data['email']);

        if ($user) {
            // Uses the address as stored, and the broker's one-a-minute limit.
            Password::sendResetLink(['email' => $user->email]);
        }

        return response()->json([
            'message' => 'If there’s an account with that email, a reset link is on its way.',
        ]);
    }

    /** Set a new password from the emailed link. Signs out every device. */
    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $stored = $this->findByEmail($data['email']);

        $status = Password::reset(
            ['email' => $stored?->email ?? $data['email'], 'token' => $data['token'], 'password' => $data['password']],
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    // The link came to this inbox, so the email is theirs.
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();

                $user->tokens()->delete();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'token' => 'That reset link has expired or was already used. Ask for a new one.',
            ]);
        }

        return response()->json(['message' => 'Your password is changed. Sign in with it now.']);
    }

    /** The link in the "confirm your email" message. */
    public function verifyEmail(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = User::find($id);

        abort_unless($user && $user->email && hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return redirect('/app/email-verified');
    }

    private function signedIn(User $user, string $deviceName, array $extra = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'token' => $user->createToken($deviceName)->plainTextToken,
            'is_new' => false,
            ...$extra,
            'user' => new UserResource($user->load('memberships.household')),
        ], $status);
    }

    private static function dummyHash(): string
    {
        static $hash;

        return $hash ??= Hash::make(Str::random(40));
    }

    private function findByEmail(string $email): ?User
    {
        return User::query()->whereRaw('lower(email) = ?', [Str::lower(trim($email))])->first();
    }

    private function sendVerification(User $user): void
    {
        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $e) {
            // Mail not set up yet shouldn't stop someone signing up.
            report($e);
        }
    }
}
