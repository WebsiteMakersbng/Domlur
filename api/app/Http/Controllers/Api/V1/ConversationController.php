<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * Real threaded messaging — legacy's chat UI was a client-side fake with a
 * canned auto-reply despite a working backend endpoint the frontend never
 * called. This is that endpoint, rebuilt around conversations rather than
 * a flat sender/recipient row per message.
 */
class ConversationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $conversations = Conversation::whereHas('participants', fn ($q) => $q->where('users.id', $user->id))
            ->with(['participants:id,name', 'messages' => fn ($q) => $q->latest()->limit(1)])
            ->get();

        return ApiResponse::ok($conversations->map(fn ($c) => $this->presentSummary($c, $user)));
    }

    /** Starts a new thread (or reuses the existing one) and sends the first message. */
    public function store(Request $request)
    {
        $data = $request->validate([
            // 'different:sender_id' is a no-op here — that compares against another
            // *input field* named sender_id, which this request never sends, so it
            // always passes. The actual self-messaging check is the explicit
            // comparison against the authenticated user below.
            'recipient_id' => ['required', 'exists:users,id'],
            'body' => ['required', 'string'],
        ]);

        if ((int) $data['recipient_id'] === $request->user()->id) {
            return ApiResponse::error('cannot_message_self', 'You cannot start a conversation with yourself.', 422);
        }

        $recipient = User::findOrFail($data['recipient_id']);
        $conversation = Conversation::findOrCreateBetween($request->user(), $recipient);

        $message = $conversation->messages()->create([
            'sender_id' => $request->user()->id,
            'body' => $data['body'],
        ]);
        $conversation->touch();

        return ApiResponse::ok($this->presentSummary($conversation->fresh(['participants']), $request->user()), message: 'Message sent.', status: 201);
    }

    public function show(Request $request, Conversation $conversation)
    {
        $this->authorize('view', $conversation);

        $conversation->load(['participants:id,name', 'messages.sender:id,name']);

        return ApiResponse::ok([
            'id' => $conversation->id,
            'participants' => $conversation->participants->map(fn ($p) => ['id' => $p->id, 'name' => $p->name]),
            'messages' => $conversation->messages->map(fn ($m) => $this->presentMessage($m, $request->user())),
        ]);
    }

    public function sendMessage(Request $request, Conversation $conversation)
    {
        $this->authorize('participate', $conversation);

        $data = $request->validate([
            'body' => ['required_without:attachment', 'nullable', 'string'],
            'attachment' => ['required_without:body', 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $message = $conversation->messages()->create([
            'sender_id' => $request->user()->id,
            'body' => $data['body'] ?? '',
            'attachment_path' => $request->hasFile('attachment') ? $request->file('attachment')->store('message-attachments', 'public') : null,
        ]);
        $conversation->touch();

        return ApiResponse::ok($this->presentMessage($message->load('sender:id,name'), $request->user()), status: 201);
    }

    public function markRead(Request $request, Conversation $conversation)
    {
        $this->authorize('participate', $conversation);

        $conversation->messages()->where('sender_id', '!=', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return ApiResponse::ok(['marked_read' => true]);
    }

    private function presentSummary(Conversation $c, User $viewer): array
    {
        $other = $c->participants->firstWhere('id', '!=', $viewer->id);
        $last = $c->messages->first();

        return [
            'id' => $c->id,
            'other_participant' => $other ? ['id' => $other->id, 'name' => $other->name] : null,
            'last_message' => $last ? $last->body : null,
            'last_message_at' => $last?->created_at->toIso8601String() ?? $c->created_at->toIso8601String(),
            'unread_count' => $c->messages()->where('sender_id', '!=', $viewer->id)->whereNull('read_at')->count(),
        ];
    }

    private function presentMessage(Message $m, User $viewer): array
    {
        return [
            'id' => $m->id,
            'sender_id' => $m->sender_id,
            'sender_name' => $m->sender->name ?? null,
            'body' => $m->body,
            'attachment_url' => $m->attachment_path ? \Storage::url($m->attachment_path) : null,
            'is_mine' => $m->sender_id === $viewer->id,
            'is_read' => (bool) $m->read_at,
            'created_at' => $m->created_at->toIso8601String(),
        ];
    }
}
