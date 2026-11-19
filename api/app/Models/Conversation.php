<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    public function participants()
    {
        return $this->belongsToMany(User::class, 'conversation_participants');
    }

    public function messages()
    {
        return $this->hasMany(Message::class)->oldest();
    }

    /**
     * Reuses an existing 1:1 thread between these two users instead of
     * spawning a duplicate. Deliberately avoids withCount()->having() here —
     * SQLite (used in tests) rejects a HAVING clause without a GROUP BY,
     * unlike MySQL, and this app has to behave identically on both.
     */
    public static function findOrCreateBetween(User $a, User $b): self
    {
        $candidateIds = self::whereHas('participants', fn ($q) => $q->where('users.id', $a->id))
            ->whereHas('participants', fn ($q) => $q->where('users.id', $b->id))
            ->pluck('id');

        foreach ($candidateIds as $id) {
            if (\DB::table('conversation_participants')->where('conversation_id', $id)->count() === 2) {
                return self::find($id);
            }
        }

        $conversation = self::create();
        $conversation->participants()->attach([$a->id, $b->id]);

        return $conversation;
    }
}
