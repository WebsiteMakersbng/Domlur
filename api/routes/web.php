<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// The React SPA's built index.html lives alongside wherever this request was
// actually served from. Deliberately NOT public_path() — on hosts that keep
// the app package in one directory and the web-served docroot in another
// (e.g. Hostinger's flatxhub_laravel vs. public_html split), public_path()
// resolves to the app's own directory, not the docroot index.php ran from,
// so it silently misses a frontend that's sitting right next to it. Asking
// PHP's own DOCUMENT_ROOT is correct in both that split-directory case and
// the normal single-folder case (local `php artisan serve` sets it too).
// The (?!api) guard keeps this from ever swallowing /api/*.
Route::get('/{any?}', function (Request $request) {
    $docRoot = $request->server('DOCUMENT_ROOT') ?: public_path();
    $indexHtml = rtrim($docRoot, '/').'/index.html';

    return file_exists($indexHtml) ? response()->file($indexHtml) : view('welcome');
})->where('any', '^(?!api).*$');
