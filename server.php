<?php

// Router for `php artisan serve` (PHP's built-in server), used only in local
// development. Forge runs nginx and never reads this file.
//
// public/app/ is a real folder holding the built web app's index.html. For a
// path like /app/calendar, the built-in server picks /app/index.html as the
// script and /calendar as the leftover path, so Laravel would think the site
// lives at /app and look for /calendar. Point it back at public/index.php so
// deep links and refreshes under /app reach the web app's route.
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = getcwd().'/index.php';
unset($_SERVER['PATH_INFO'], $_SERVER['ORIG_PATH_INFO']);

// Pass on its `return false`, which tells the server to send a real file as is.
return require __DIR__.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
