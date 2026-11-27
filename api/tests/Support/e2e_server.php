<?php

/**
 * Router script for the disposable browser-test API (`php -S … tests/Support/e2e_server.php`, see webapp/e2e/start-api.sh).
 * It boots the app the standard way, independent of the deployment-specific layout in public/index.php.
 */

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// The browser suite signs in from one address more often than the login limit (10 a minute) allows, so a fast run fails
// with HTTP 429. When the test run asks for it, each sign-in counts as a different visitor. The app's limit is unchanged.
if (getenv('E2E_SEPARATE_LOGINS') && str_starts_with($_SERVER['REQUEST_URI'], '/api/v1/auth/login')) {
    $_SERVER['REMOTE_ADDR'] = '127.'.random_int(1, 254).'.'.random_int(0, 255).'.'.random_int(1, 254);
}

require __DIR__.'/../../vendor/autoload.php';

(require_once __DIR__.'/../../bootstrap/app.php')->handleRequest(Request::capture());
