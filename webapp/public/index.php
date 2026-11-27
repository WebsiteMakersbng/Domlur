<?php

/**
 * Front controller for hosts where the website and the API share one web folder (Hostinger). The build copies this file
 * next to index.html, and .htaccess sends /api/* here. The API itself lives outside the web folder, in a folder named
 * "domlur_api" beside it or in the account's home folder, so a website redeploy does not touch it.
 */

foreach ([dirname(__DIR__).'/domlur_api', dirname(__DIR__, 3).'/domlur_api'] as $api) {
    if (@is_file($api.'/vendor/autoload.php')) {
        define('LARAVEL_START', microtime(true));

        if (file_exists($maintenance = $api.'/storage/framework/maintenance.php')) {
            require $maintenance;
        }

        require $api.'/vendor/autoload.php';
        (require_once $api.'/bootstrap/app.php')->handleRequest(Illuminate\Http\Request::capture());

        return;
    }
}

// No API installed: say so to API calls, and keep serving the website for everything else.
if (str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
    http_response_code(503);
    header('Content-Type: application/json');
    echo json_encode(['message' => 'The server is not installed yet.']);

    return;
}

header('Content-Type: text/html; charset=utf-8');
readfile(__DIR__.'/index.html');
