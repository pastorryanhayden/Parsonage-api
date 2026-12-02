<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/app');

// The React web app (built from web/ into public/app). Any path under /app
// that isn't a real file gets index.html, so links and refreshes work.
Route::get('/app/{path?}', function () {
    $index = public_path('app/index.html');

    abort_unless(is_file($index), 404, 'The web app has not been built. Run: npm --prefix web ci && npm --prefix web run build');

    return response()->file($index, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-cache',
    ]);
})->where('path', '.*');
