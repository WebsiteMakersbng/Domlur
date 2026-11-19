<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

class ConversationPolicy
{
    /** Staff can read any thread — matches the "Admin: View" cell on messaging. */
    public function view(User $user, Conversation $conversation): bool
    {
        return $user->isAdmin() || $this->participate($user, $conversation);
    }

    /** Sending into or marking a thread read stays participant-only — staff read, they don't act as a party to it. */
    public function participate(User $user, Conversation $conversation): bool
    {
        return $conversation->participants()->where('users.id', $user->id)->exists();
    }
}
