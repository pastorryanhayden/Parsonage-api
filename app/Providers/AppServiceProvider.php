<?php

namespace App\Providers;

use App\Auth\AppleTokenVerifier;
use App\Auth\JwksAppleTokenVerifier;
use App\Models\User;
use App\Services\Alexa\AmazonRequestVerifier;
use App\Services\Alexa\RequestVerifier;
use App\Services\Calendar\Sync\DnsHostResolver;
use App\Services\Calendar\Sync\HostResolver;
use App\Support\CurrentHousehold;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentHousehold::class);

        $this->app->bind(HostResolver::class, DnsHostResolver::class);

        $this->app->bind(RequestVerifier::class, AmazonRequestVerifier::class);

        $this->app->bind(AppleTokenVerifier::class, fn () => new JwksAppleTokenVerifier(
            config('services.apple.client_ids', []),
        ));
    }

    public function boot(): void
    {
        JsonResource::withoutWrapping();

        $this->configureSignIn();
    }

    private function configureSignIn(): void
    {
        // At least 10 characters. In production, also refuse passwords found in
        // known breaches (Have I Been Pwned; only a hash prefix leaves the server).
        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->uncompromised()
            : Password::min(10));

        // Five tries a minute per email from one place, and 20 a minute per place.
        RateLimiter::for('password-sign-in', fn (Request $request) => [
            Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by($request->ip()),
        ]);

        // On top of this, each challenge dies after five wrong codes
        // (App\Auth\SignInChallenge), and a new one needs the password again.
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        // Password checks and code entry in your account settings.
        RateLimiter::for('account-codes', fn (Request $request) => Limit::perMinute(6)->by(
            $request->user() ? 'user:'.$request->user()->id : $request->ip(),
        ));

        // Anything that can send an email.
        RateLimiter::for('account-emails', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        // Links in emails open the web app, which calls the API.
        ResetPassword::createUrlUsing(fn (User $user, string $token) => rtrim(config('app.url'), '/')
            .'/app/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]));

        VerifyEmail::createUrlUsing(fn (User $user) => URL::temporarySignedRoute(
            'verification.verify',
            now()->addDay(),
            ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
        ));
    }
}
