<?php

/**
 * Child process for MarketplaceQuotaConcurrencyTest. Boots the app against the database given by the
 * environment, waits until a shared start instant, then performs ONE staff approval through the real
 * HTTP kernel (routes, middleware, controllers) and prints a single JSON line with the outcome.
 *
 * usage: php tests/Support/concurrent_approve.php <listing|banner> <id> <staffUserId> <startAtUnixFloat>
 */

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;

[, $kind, $id, $userId, $startAt] = $argv + [null, null, null, null, null];
if (! in_array($kind, ['listing', 'banner'], true) || ! $id || ! $userId || ! $startAt) {
    fwrite(STDERR, "usage: concurrent_approve.php <listing|banner> <id> <staffUserId> <startAt>\n");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

$user = App\Models\User::findOrFail((int) $userId);
Sanctum::actingAs($user, ['*']);

// Everyone has booted by now; release all workers at the same instant.
while (microtime(true) < (float) $startAt) {
    usleep(200);
}

$request = Request::create("/api/v1/admin/marketplace/{$kind}s/{$id}/approve", 'POST');
$request->headers->set('Accept', 'application/json');
$response = $app->make(HttpKernel::class)->handle($request);
$body = json_decode($response->getContent(), true);

echo json_encode([
    'status' => $response->getStatusCode(),
    'code' => $body['error']['code'] ?? null,
]), "\n";
