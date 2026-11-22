<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Refuses a misconfigured environment before anything is deployed or switched on. Read-only.
 *
 *   marketplace:preflight production            production stays OFF (default for this release)
 *   marketplace:preflight staging               isolated staging: marketplace + simulator ON, live checkout OFF, real secret
 *   marketplace:preflight production --launch   what must be true to switch the marketplace on in production
 */
class MarketplacePreflight extends Command
{
    /** There is no live payment gateway in this codebase, so a production launch cannot pass until one is built and reviewed. */
    private const LIVE_GATEWAY_IMPLEMENTED = false;

    protected $signature = 'marketplace:preflight {target : staging|production} {--launch : Check the conditions for switching the marketplace ON in production}';

    protected $description = 'Check marketplace flags and secrets for staging or production before deploying';

    public function handle(): int
    {
        $target = $this->argument('target');
        if (! in_array($target, ['staging', 'production'], true)) {
            $this->error('Target must be staging or production.');

            return self::INVALID;
        }
        $enabled = (bool) config('marketplace.enabled');
        $sim = (bool) config('marketplace.billing.simulator');
        $live = (bool) config('marketplace.billing.live_checkout');
        $secret = (string) config('marketplace.billing.webhook_secret');
        $env = app()->environment();
        $checks = [];

        if ($target === 'staging') {
            $checks['APP_ENV is not production'] = $env !== 'production';
            $checks['MARKETPLACE_ENABLED is on (staging exercises the marketplace)'] = $enabled;
            $checks['MARKETPLACE_BILLING_SIMULATOR is on (test payments)'] = $sim;
            $checks['MARKETPLACE_LIVE_CHECKOUT is off'] = ! $live;
            $checks['MARKETPLACE_BILLING_WEBHOOK_SECRET is set (24+ chars)'] = strlen($secret) >= 24;
            $checks['Mail is not the array driver'] = config('mail.default') !== 'array';
            $checks['Database is not an in-memory SQLite'] = config('database.connections.'.config('database.default').'.database') !== ':memory:';
            $checks['APP_DEBUG is off'] = ! config('app.debug');
        } elseif (! $this->option('launch')) {
            $checks['MARKETPLACE_ENABLED is off'] = ! $enabled;
            $checks['MARKETPLACE_BILLING_SIMULATOR is off'] = ! $sim;
            $checks['MARKETPLACE_LIVE_CHECKOUT is off'] = ! $live;
            $checks['No sandbox webhook secret is configured in production'] = $secret === '';
            $checks['APP_DEBUG is off'] = ! config('app.debug');
        } else {
            $checks['MARKETPLACE_BILLING_SIMULATOR is off'] = ! $sim;
            $checks['APP_DEBUG is off'] = ! config('app.debug');
            $checks['A live payment gateway is implemented and reviewed'] = self::LIVE_GATEWAY_IMPLEMENTED;
            $checks['MARKETPLACE_LIVE_CHECKOUT is on (live gateway)'] = $live;
            $checks['Mail is not the array/log driver'] = ! in_array(config('mail.default'), ['array', 'log'], true);
        }

        $failed = 0;
        foreach ($checks as $label => $ok) {
            $this->line(($ok ? ' PASS ' : ' FAIL ').$label);
            $failed += $ok ? 0 : 1;
        }
        $this->line($failed ? "{$failed} check(s) failed." : 'All checks passed.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
