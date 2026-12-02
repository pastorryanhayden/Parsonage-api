<?php

use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// The web app signs in with a bearer token like the iPhone app, so these
// pages need no session or cookies.
Route::withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
])->group(function () {
    Route::redirect('/', '/app');

    // The React web app (built from web/ into public/app). Any path under /app
    // that isn't a real file gets index.html, so links and refreshes work.
    Route::get('/app/{path?}', function () {
        $index = public_path('app/index.html');

        abort_unless(is_file($index), 404, 'The web app has not been built. Run: npm --prefix web ci && npm --prefix web run build');

        return response(file_get_contents($index), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    })->where('path', '.*');
});
