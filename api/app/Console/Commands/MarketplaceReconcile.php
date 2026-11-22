<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\CustomerEntitlement;
use App\Models\MarketplaceOrder;
use App\Models\MarketplacePaymentEvent;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use Illuminate\Console\Command;

/**
 * Read-only reconciliation of marketplace money against access. It never changes anything. Run it daily on staging and
 * production-like environments, and compare the paid totals with the payment provider's settlement report.
 */
class MarketplaceReconcile extends Command
{
    protected $signature = 'marketplace:billing:reconcile {--stale-hours=24 : Orders still open after this long are listed} {--json : Machine-readable output} {--strict : Exit with code 1 if anything needs attention}';

    protected $description = 'Read-only report of marketplace payments that need attention (refunds, stuck orders, orders without access)';

    public function handle(): int
    {
        $stale = now()->subHours((int) $this->option('stale-hours'));
        $paid = MarketplaceOrder::where('status', 'paid');

        $issues = [
            'paid_without_access' => MarketplaceOrder::where('status', 'paid')->where(function ($q) {
                $q->whereNull('fulfilled_at')
                    ->orWhere(fn ($x) => $x->where('audience', 'customer')->whereNotIn('id', CustomerEntitlement::whereNotNull('order_id')->select('order_id')))
                    ->orWhere(fn ($x) => $x->where('audience', 'vendor')->whereNotIn('id', VendorEntitlement::whereNotNull('order_id')->select('order_id')));
            })->pluck('uuid')->all(),
            'access_from_unpaid_order' => array_merge(
                CustomerEntitlement::whereNotNull('order_id')->whereIn('order_id', MarketplaceOrder::where('status', '!=', 'paid')->select('id'))->pluck('id')->map(fn ($i) => "customer_entitlement:$i")->all(),
                VendorEntitlement::whereNotNull('order_id')->whereIn('order_id', MarketplaceOrder::where('status', '!=', 'paid')->select('id'))->pluck('id')->map(fn ($i) => "vendor_entitlement:$i")->all(),
            ),
            'refund_candidates_duplicate_payment' => AuditLog::where('action', 'marketplace.duplicate_payment')->get()->map(fn ($a) => ($a->metadata['payment_id'] ?? '?').' on order '.$a->auditable_id)->all(),
            'paid_while_business_not_verified' => AuditLog::where('action', 'marketplace.payment_while_not_verified')->get()->map(fn ($a) => 'order '.$a->auditable_id.' vendor '.($a->metadata['vendor_id'] ?? '?').' ('.($a->metadata['vendor_status'] ?? '?').')')->all(),
            'rejected_payment_events' => MarketplacePaymentEvent::where('status', 'rejected')->pluck('event_id')->all(),
            'unmatched_payment_events' => MarketplacePaymentEvent::where('status', 'unmatched')->pluck('event_id')->all(),
            'stale_open_orders' => MarketplaceOrder::whereIn('status', ['created', 'pending'])->where('created_at', '<', $stale)->pluck('uuid')->all(),
            'paid_vendor_orders_for_missing_business' => MarketplaceOrder::where('status', 'paid')->where('audience', 'vendor')->whereNotIn('vendor_id', Vendor::select('id'))->pluck('uuid')->all(),
        ];

        $totals = [
            'paid_orders' => (clone $paid)->count(),
            'paid_amount_paise' => (int) (clone $paid)->sum('amount_paise'),
            'paid_customer_paise' => (int) (clone $paid)->where('audience', 'customer')->sum('amount_paise'),
            'paid_vendor_paise' => (int) (clone $paid)->where('audience', 'vendor')->sum('amount_paise'),
            'failed_orders' => MarketplaceOrder::where('status', 'failed')->count(),
            'open_orders' => MarketplaceOrder::whereIn('status', ['created', 'pending'])->count(),
        ];
        $attention = collect($issues)->filter(fn ($v) => count($v) > 0)->all();

        if ($this->option('json')) {
            $this->line(json_encode(['totals' => $totals, 'issues' => $issues, 'needs_attention' => array_keys($attention)], JSON_PRETTY_PRINT));
        } else {
            $this->info('Marketplace reconciliation (read-only)');
            $this->table(['Total', 'Value'], collect($totals)->map(fn ($v, $k) => [$k, $v])->values()->all());
            foreach ($issues as $name => $rows) {
                $this->line(sprintf('%s %s: %d', count($rows) ? '!!' : 'ok', $name, count($rows)));
                foreach (array_slice($rows, 0, 20) as $r) {
                    $this->line('     - '.$r);
                }
            }
            $this->line('Compare paid_amount_paise with the provider settlement report for the same period. Refunds are issued in the provider dashboard and are not recorded here yet.');
        }

        return $this->option('strict') && $attention ? self::FAILURE : self::SUCCESS;
    }
}
