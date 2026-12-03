<?php

namespace App\Providers;

use App\Auth\AppleTokenVerifier;
use App\Auth\JwksAppleTokenVerifier;
use App\Services\Alexa\AmazonRequestVerifier;
use App\Services\Alexa\RequestVerifier;
use App\Services\Calendar\Sync\DnsHostResolver;
use App\Services\Calendar\Sync\HostResolver;
use App\Support\CurrentHousehold;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;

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
    }
}
