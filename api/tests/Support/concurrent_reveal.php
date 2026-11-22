<?php

/**
 * Child process for MarketplaceRevealConcurrencyTest. Boots the app against the database given by the environment,
 * waits until a shared start instant, then performs ONE contact reveal through the real HTTP kernel and prints a
 * single JSON line with the outcome.
 *
 * usage: php tests/Support/concurrent_reveal.php <listingSlug> <userId> <startAtUnixFloat>
 */

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;

[, $slug, $userId, $startAt] = $argv + [null, null, null, null];
if (! $slug || ! $userId || ! $startAt) {
    fwrite(STDERR, "usage: concurrent_reveal.php <slug> <userId> <startAt>\n");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

Sanctum::actingAs(App\Models\User::findOrFail((int) $userId), ['*']);

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

$request = Request::create("/api/v1/marketplace/listings/{$slug}/reveal-contact", 'POST');
$request->headers->set('Accept', 'application/json');
$response = $app->make(HttpKernel::class)->handle($request);
$body = json_decode($response->getContent(), true);

echo json_encode([
    'status' => $response->getStatusCode(),
    'code' => $body['error']['code'] ?? null,
    'used' => $body['data']['quota']['used'] ?? ($body['quota']['used'] ?? null),
    'charged' => $body['data']['quota']['charged'] ?? null,
]), "\n";
