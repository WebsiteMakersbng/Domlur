<?php

/**
 * Router script for the disposable browser-test API (`php -S … tests/Support/e2e_server.php`, see webapp/e2e/start-api.sh).
 * It boots the app the standard way, independent of the deployment-specific layout in public/index.php.
 */

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

require __DIR__.'/../../vendor/autoload.php';

(require_once __DIR__.'/../../bootstrap/app.php')->handleRequest(Request::capture());
