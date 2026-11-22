<?php

/**
 * Child process for MarketplaceBillingConcurrencyTest. Boots the app against the database given by the environment,
 * waits until a shared start instant, then POSTs ONE signed sandbox webhook through the real HTTP kernel and prints a
 * single JSON line with the outcome.
 *
 * usage: php tests/Support/concurrent_webhook.php <base64RawBody> <startAtUnixFloat>
 */

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;

[, $b64, $startAt] = $argv + [null, null, null];
if (! $b64 || ! $startAt) {
    fwrite(STDERR, "usage: concurrent_webhook.php <base64Body> <startAt>\n");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

$body = base64_decode($b64, true);
$secret = (string) config('marketplace.billing.webhook_secret');
$signature = App\Services\Marketplace\Billing\SandboxGateway::sign($body, $secret);

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

$request = Request::create('/api/v1/marketplace/billing/webhooks/sandbox', 'POST', [], [], [], [
    'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_MARKETPLACE_SIGNATURE' => $signature,
], $body);
$response = $app->make(HttpKernel::class)->handle($request);
$decoded = json_decode($response->getContent(), true);

echo json_encode([
    'status' => $response->getStatusCode(),
    'outcome' => $decoded['data']['outcome'] ?? ($decoded['error']['code'] ?? null),
]), "\n";
