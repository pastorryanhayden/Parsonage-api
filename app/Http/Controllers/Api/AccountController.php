<?php

namespace App\Http\Controllers\Api;

use App\Auth\TwoFactor;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Your own sign-in settings: name and email, a password (also for an account
 * that so far only used Sign in with Apple), and two-factor codes.
 */
class AccountController extends ApiController
{
    public function update(Request $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255'],
            'current_password' => ['nullable', 'string', 'max:255'],
        ]);

        if (isset($data['name'])) {
            $user->name = trim($data['name']);
        }

        if (isset($data['email'])) {
            $email = Str::lower(trim($data['email']));

            if ($email !== Str::lower((string) $user->email)) {
                if ($user->hasPassword()) {
                    $this->checkCurrentPassword($user, $data['current_password'] ?? null);
                }

                $taken = User::query()
                    ->whereRaw('lower(email) = ?', [$email])
                    ->whereKeyNot($user->id)
                    ->exists();

                if ($taken) {
                    throw ValidationException::withMessages(['email' => 'Another account already uses that email.']);
                }

                $user->email = $email;
                $user->email_verified_at = null;
            }
        }

        $user->save();

        if ($user->wasChanged('email')) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (Throwable $e) {
                report($e);
            }
        }

        return new UserResource($user->load('memberships.household'));
    }

    /**
     * Set or change your password. An Apple-only account can add one without a
     * current password, since it's already signed in. Changing a password signs
     * out your other devices.
     */
    public function password(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'current_password' => [$user->hasPassword() ? 'required' : 'nullable', 'string', 'max:255'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        if (! $user->email) {
            throw ValidationException::withMessages(['email' => 'Add your email first. It’s what you sign in with.']);
        }

        $hadPassword = $user->hasPassword();

        if ($hadPassword) {
            $this->checkCurrentPassword($user, $data['current_password']);
        }

        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();

        if ($hadPassword) {
            $this->signOutOtherDevices($request);
        }

        return response()->json([
            'message' => $hadPassword ? 'Password changed.' : 'Password added. You can sign in with your email now.',
            'user' => new UserResource($user->load('memberships.household')),
        ]);
    }

    public function twoFactorStatus(Request $request, TwoFactor $twoFactor): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'enabled' => $user->hasTwoFactor(),
            'recovery_codes_left' => $user->hasTwoFactor() ? $twoFactor->recoveryCodesLeft($user) : 0,
        ]);
    }

    /**
     * Start two-factor setup: a new secret and its QR code. Nothing changes for
     * sign-in until a code is confirmed.
     */
    public function enableTwoFactor(Request $request, TwoFactor $twoFactor): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate(['current_password' => ['required', 'string', 'max:255']]);

        if (! $user->hasPassword()) {
            throw ValidationException::withMessages(['password' => 'Add a password first. Two-factor codes are for signing in with your password.']);
        }

        $this->checkCurrentPassword($user, $data['current_password']);

        if ($user->hasTwoFactor()) {
            return response()->json(['message' => 'Two-factor is already on.'], 409);
        }

        $secret = $twoFactor->newSecret();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
        ])->save();

        $url = $twoFactor->otpauthUrl($user, $secret);

        return response()->json([
            'secret' => $secret,
            'otpauth_url' => $url,
            'qr_svg' => $twoFactor->qrSvg($url),
        ]);
    }

    /** Finish setup with a code from the app. Returns the recovery codes, once. */
    public function confirmTwoFactor(Request $request, TwoFactor $twoFactor): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        if ($user->hasTwoFactor()) {
            return response()->json(['message' => 'Two-factor is already on.'], 409);
        }

        if (! $user->two_factor_secret) {
            throw ValidationException::withMessages(['code' => 'Start two-factor setup first.']);
        }

        if (! $twoFactor->verify($user, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code didn’t work. Check the app and try the newest one.']);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $codes = $twoFactor->replaceRecoveryCodes($user);

        return response()->json(['enabled' => true, 'recovery_codes' => $codes]);
    }

    /** New recovery codes; the old ones stop working. */
    public function recoveryCodes(Request $request, TwoFactor $twoFactor): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate(['current_password' => ['required', 'string', 'max:255']]);

        $this->checkCurrentPassword($user, $data['current_password']);

        abort_unless($user->hasTwoFactor(), 409, 'Two-factor isn’t on.');

        return response()->json(['recovery_codes' => $twoFactor->replaceRecoveryCodes($user)]);
    }

    /** Turn two-factor off: needs your password and a current code (or a recovery code). */
    public function disableTwoFactor(Request $request, TwoFactor $twoFactor): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'code' => [$user->hasTwoFactor() ? 'required' : 'nullable', 'string', 'max:32'],
        ]);

        $this->checkCurrentPassword($user, $data['current_password']);

        if ($user->hasTwoFactor() && ! $twoFactor->verifyAny($user, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code didn’t work.']);
        }

        $twoFactor->disable($user);

        return response()->json(['enabled' => false]);
    }

    /** Send the "confirm your email" message again. */
    public function resendVerification(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasVerifiedEmail() || ! $user->email) {
            return response()->json(['message' => 'Your email is already confirmed.']);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['message' => 'Sent. Check your email for the link.']);
    }

    private function checkCurrentPassword(User $user, ?string $password): void
    {
        if (! $user->hasPassword() || ! $password || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'That isn’t your current password.']);
        }
    }

    private function signOutOtherDevices(Request $request): void
    {
        $current = $request->user()->currentAccessToken();
        $request->user()->tokens()
            ->when($current?->getKey(), fn ($q, $id) => $q->whereKeyNot($id))
            ->delete();
    }
}
