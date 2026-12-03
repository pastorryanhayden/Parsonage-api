<?php

namespace App\Http\Controllers\Api;

use App\Auth\AppleTokenVerifier;
use App\Auth\InvalidAppleToken;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends ApiController
{
    /**
     * Sign in with Apple. The app sends Apple's identity token (and, on the
     * very first sign-in, the name Apple hands the app); we return an API token.
     */
    public function apple(Request $request, AppleTokenVerifier $verifier): JsonResponse
    {
        $data = $request->validate([
            'identity_token' => ['required', 'string'],
            'name' => ['nullable', 'string', 'max:100'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        try {
            $identity = $verifier->verify($data['identity_token']);
        } catch (InvalidAppleToken $e) {
            return response()->json(['message' => 'Sign in with Apple failed.'], 401);
        }

        $user = User::query()->where('apple_sub', $identity->sub)->first();

        if (! $user && $identity->email) {
            // Link an account first made another way (email and password, or the
            // dev token command), but only once that account has confirmed the
            // email. Otherwise anyone could sign up with your address first and
            // have your Apple sign-in land in their account.
            $user = User::query()
                ->whereRaw('lower(email) = ?', [strtolower($identity->email)])
                ->whereNull('apple_sub')
                ->whereNotNull('email_verified_at')
                ->first();
            $user?->update(['apple_sub' => $identity->sub]);
        }

        $isNew = false;

        if (! $user) {
            $isNew = true;
            $emailFree = $identity->email
                && ! User::query()->whereRaw('lower(email) = ?', [strtolower($identity->email)])->exists();

            $user = User::create([
                'apple_sub' => $identity->sub,
                // If an unconfirmed password account holds this email, this
                // account starts without one; it can add an email later.
                'email' => $emailFree ? $identity->email : null,
                'name' => ($data['name'] ?? null) ?: ($identity->email ? strtok($identity->email, '@') : 'New member'),
            ]);

            if ($emailFree) {
                // Apple only hands over email addresses it has verified.
                $user->forceFill(['email_verified_at' => now()])->save();
            }
        } elseif (! empty($data['name']) && $user->name === 'New member') {
            $user->update(['name' => $data['name']]);
        }

        $token = $user->createToken($data['device_name'])->plainTextToken;

        return response()->json([
            'token' => $token,
            'is_new' => $isNew,
            'user' => new UserResource($user->load('memberships.household')),
        ], $isNew ? 201 : 200);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('memberships.household'));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(null, 204);
    }
}
