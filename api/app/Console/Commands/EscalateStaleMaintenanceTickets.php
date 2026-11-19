<?php

namespace App\Console\Commands;

use App\Models\MaintenanceTicket;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Console\Command;

class EscalateStaleMaintenanceTickets extends Command
{
    protected $signature = 'maintenance:escalate-stale {--hours=48 : Flag tickets stuck in one open status past this many hours}';

    protected $description = 'Flag and notify staff/PMs about maintenance tickets stuck in one status too long';

    /** Terminal statuses never need escalating — only these can go stale waiting on someone. */
    private const ESCALATABLE_STATUSES = ['open', 'assigned', 'accepted', 'in_progress', 'waiting_parts'];

    public function handle(NotificationDispatcher $notifications): int
    {
        $hours = (int) $this->option('hours');
        $cutoff = now()->subHours($hours);

        $tickets = MaintenanceTicket::whereIn('status', self::ESCALATABLE_STATUSES)
            ->whereNull('escalated_at')
            ->where('updated_at', '<=', $cutoff)
            ->with(['listing.owner', 'assignee'])
            ->get();

        foreach ($tickets as $ticket) {
            $ticket->update(['escalated_at' => now()]);

            $title = $ticket->listing->title ?? 'a property';
            $message = "A {$ticket->category} ticket ({$ticket->urgency} urgency) at \"{$title}\" has been stuck as \"{$ticket->status}\" for over {$hours} hours.";

            if ($owner = $ticket->listing?->owner) {
                $notifications->notify($owner, 'maintenance', 'Maintenance ticket stalled', $message);
            }
        }

        $this->info("Escalated {$tickets->count()} stale maintenance ticket(s).");

        return self::SUCCESS;
    }
}
