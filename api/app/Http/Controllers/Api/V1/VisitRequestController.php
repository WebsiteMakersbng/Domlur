<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\VisitRequest;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class VisitRequestController extends Controller
{
    /** The tenant proposes a time up front — the PM can accept it as-is or pick a different one via updateStatus(). */
    public function store(Request $request, NotificationDispatcher $notifications)
    {
        $data = $request->validate([
            'listing_id' => ['required', 'exists:listings,id'],
            'preferred_at' => ['nullable', 'date', 'after:now'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($request->user()->isPropertyManager()) {
            return ApiResponse::error('pm_cannot_apply', 'Property managers cannot request a visit.', 422);
        }

        // requested_at defaults to CURRENT_TIMESTAMP at the DB level, but
        // Eloquent's create() never reloads DB-generated defaults into the
        // in-memory model — present() would crash on a null value below.
        $visit = VisitRequest::create($data + ['user_id' => $request->user()->id, 'status' => 'requested', 'requested_at' => now()]);
        $visit->load('listing:id,title,owner_id');

        if ($owner = $visit->listing?->owner) {
            $when = $visit->preferred_at ? ' for '.$visit->preferred_at->format('D, M j \a\t g:ia') : '';
            $notifications->notify($owner, 'visit', 'Visit requested', "{$request->user()->name} requested a visit{$when} for \"{$visit->listing->title}\".");
        }

        return ApiResponse::ok($this->present($visit), message: 'Visit requested.', status: 201);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = VisitRequest::with(['listing:id,title,owner_id', 'user:id,name,phone']);

        if (! $user->isAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhereHas('listing', fn ($l) => $l->where('owner_id', $user->id));
            });
        }

        return ApiResponse::ok($query->latest()->get()->map($this->present(...)));
    }

    public function updateStatus(Request $request, VisitRequest $visitRequest, NotificationDispatcher $notifications)
    {
        $this->authorize('updateStatus', $visitRequest);

        $data = $request->validate([
            'status' => ['required', 'in:scheduled,completed,cancelled'],
            'scheduled_at' => ['required_if:status,scheduled', 'nullable', 'date'],
        ]);

        $visitRequest->update($data);
        $visitRequest->load('listing:id,title');

        if ($data['status'] === 'scheduled' && $visitRequest->user) {
            $when = $visitRequest->scheduled_at->format('D, M j \a\t g:ia');
            $notifications->notify($visitRequest->user, 'visit', 'Visit confirmed', "Your visit for \"{$visitRequest->listing->title}\" is confirmed for {$when}.");
        }

        return ApiResponse::ok($this->present($visitRequest));
    }

    public function cancel(Request $request, VisitRequest $visitRequest)
    {
        $this->authorize('cancel', $visitRequest);

        $visitRequest->update(['status' => 'cancelled']);

        return ApiResponse::ok($this->present($visitRequest));
    }

    private function present(VisitRequest $v): array
    {
        return [
            'id' => $v->id,
            'listing_id' => $v->listing_id,
            'listing_title' => $v->listing->title ?? null,
            'requester_name' => $v->user->name ?? null,
            'requested_at' => $v->requested_at->toIso8601String(),
            'preferred_at' => $v->preferred_at?->toIso8601String(),
            'scheduled_at' => $v->scheduled_at?->toIso8601String(),
            'status' => $v->status,
            'notes' => $v->notes,
        ];
    }
}
