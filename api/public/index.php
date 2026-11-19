<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// public_html/ is 3 levels deep from home:
// /home/u332356793/domains/darkturquoise.../public_html/
// So ../../../ reaches /home/u332356793/
// flatxhub_laravel/ sits directly in /home/u332356793/

if (file_exists($maintenance = __DIR__.'/../../../flatxhub_laravel/storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/../../../flatxhub_laravel/vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/../../../flatxhub_laravel/bootstrap/app.php';

$app->handleRequest(Request::capture());
