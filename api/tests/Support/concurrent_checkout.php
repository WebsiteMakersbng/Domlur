<?php

/**
 * Child process for MarketplaceBillingConcurrencyTest. Boots the app against the database given by the environment,
 * waits until a shared start instant, then starts ONE customer checkout through the real HTTP kernel and prints a
 * single JSON line with the status and order id.
 *
 * usage: php tests/Support/concurrent_checkout.php <userId> <startAtUnixFloat>
 */

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;

[, $userId, $startAt] = $argv + [null, null, null];
if (! $userId || ! $startAt) {
    fwrite(STDERR, "usage: concurrent_checkout.php <userId> <startAt>\n");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

Sanctum::actingAs(App\Models\User::findOrFail((int) $userId), ['*']);

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

$request = Request::create('/api/v1/marketplace/billing/customer/orders', 'POST');
$request->headers->set('Accept', 'application/json');
$response = $app->make(HttpKernel::class)->handle($request);
$body = json_decode($response->getContent(), true);

echo json_encode(['status' => $response->getStatusCode(), 'id' => $body['data']['id'] ?? null]), "\n";
