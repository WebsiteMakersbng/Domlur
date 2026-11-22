<?php

namespace App\Services\Marketplace\Billing;

use App\Mail\PlanExpiryReminderMail;
use App\Models\CustomerEntitlement;
use App\Models\MarketplaceExpiryReminder;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * In-app and email reminders 7, 3 and 1 day before a plan window ends.
 *
 * - Only the LAST window of a customer/business is reminded about: once someone has renewed (a later window exists)
 *   the running window stays quiet, and the renewal window gets its own reminders as it nears its end.
 * - One threshold per run: the smallest N (7, 3 or 1) that the remaining time has crossed. A run that was missed
 *   catches up with the current threshold instead of sending several at once.
 * - marketplace_expiry_reminders is unique per (kind, window, recipient, threshold) and each channel carries its own
 *   sent-at stamp, so running the job again (or twice at once) never repeats a reminder.
 */
class ExpiryReminderService
{
    public function __construct(private NotificationDispatcher $notifications)
    {
    }

    /** @return array{windows:int,in_app:int,email:int,email_failed:int,errors:int} */
    public function run(?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy()->utc();
        $thresholds = collect(config('marketplace.billing.reminder_days', [7, 3, 1]))->map(fn ($d) => (int) $d)->sort()->values();
        $horizon = $now->copy()->addDays($thresholds->last());
        $stats = ['windows' => 0, 'in_app' => 0, 'email' => 0, 'email_failed' => 0, 'errors' => 0];

        $customers = CustomerEntitlement::where('status', 'active')->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->where('ends_at', '<=', $horizon)->get();
        foreach ($customers as $window) {
            $hasLater = CustomerEntitlement::where('user_id', $window->user_id)->where('status', 'active')->where('ends_at', '>', $window->ends_at)->exists();
            $user = User::find($window->user_id);
            if ($hasLater || ! $user) {
                continue;
            }
            $stats['windows']++;
            $this->remind('customer', $window->id, $user, $window->ends_at, $now, $thresholds, 'your customer plan', $stats);
        }

        $vendors = VendorEntitlement::where('status', 'active')->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->where('ends_at', '<=', $horizon)->get();
        foreach ($vendors as $window) {
            $hasLater = VendorEntitlement::where('vendor_id', $window->vendor_id)->where('status', 'active')->where('ends_at', '>', $window->ends_at)->exists();
            $vendor = Vendor::with('members')->find($window->vendor_id);
            if ($hasLater || ! $vendor) {
                continue;
            }
            $stats['windows']++;
            foreach ($vendor->members as $member) {
                $this->remind('vendor', $window->id, $member, $window->ends_at, $now, $thresholds, "the vendor plan for \"{$vendor->name}\"", $stats);
            }
        }

        return $stats;
    }

    private function remind(string $kind, int $windowId, User $user, Carbon $endsAt, Carbon $now, $thresholds, string $what, array &$stats): void
    {
        $remainingDays = $now->floatDiffInDays($endsAt, false);
        $days = $thresholds->first(fn ($d) => $remainingDays <= $d);
        if ($days === null) {
            return;
        }

        $when = $endsAt->copy()->timezone('Asia/Kolkata')->format('j M Y, g:i A').' IST';
        $unit = $days === 1 ? 'day' : 'days';
        $heading = "Your plan expires in {$days} {$unit}";
        $body = "{$what} expires in {$days} {$unit} (on {$when}). Renew before then and 30 days are added to your current expiry, so no time is lost.";
        $body = ucfirst($body);
        $preferences = $user->notification_preferences ?? [];

        // One recipient's failure must never stop the batch: it is reported and left eligible for the next run.
        try {
            DB::transaction(function () use ($kind, $windowId, $user, $days, $heading, $body, $preferences, &$stats) {
                DB::table('marketplace_expiry_reminders')->insertOrIgnore([
                    'kind' => $kind, 'entitlement_id' => $windowId, 'user_id' => $user->id, 'days_before' => $days, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $row = MarketplaceExpiryReminder::where(['kind' => $kind, 'entitlement_id' => $windowId, 'user_id' => $user->id, 'days_before' => $days])->lockForUpdate()->firstOrFail();

                if (! $row->in_app_sent_at) {
                    $this->notifications->notify($user, 'marketplace', $heading, $body);
                    $row->in_app_sent_at = now();
                    $stats['in_app']++;
                }
                if (! $row->email_sent_at && $user->email) {
                    if (($preferences['marketplace'] ?? true) === false) {
                        $row->email_sent_at = now(); // opted out: nothing to retry
                    } else {
                        try {
                            Mail::to($user->email)->send(new PlanExpiryReminderMail($heading, $body, $kind));
                            $row->email_sent_at = now();
                            $stats['email']++;
                        } catch (Throwable $e) {
                            // Not stamped: the next run retries this email. The in-app reminder above stays recorded.
                            report($e);
                            $stats['email_failed']++;
                        }
                    }
                }
                $row->save();
            });
        } catch (Throwable $e) {
            report($e);
            $stats['errors']++;
        }
    }
}
