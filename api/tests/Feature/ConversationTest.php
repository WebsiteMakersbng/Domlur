<?php

namespace Tests\Feature;

/**
 * Rebuilt from scratch after the messages table moved to conversation
 * threading — the old flat sender/recipient endpoint no longer matched the
 * schema at all.
 */
class ConversationTest extends ApiTestCase
{
    public function test_starting_a_conversation_reuses_the_same_thread(): void
    {
        $a = $this->makeUser(['tenant']);
        $b = $this->makeUser(['property_manager']);

        $first = $this->actingAs($a)
            ->postJson('/api/v1/conversations', ['recipient_id' => $b->id, 'body' => 'Is this still available?'])
            ->assertStatus(201)
            ->json('data.id');

        $second = $this->actingAs($b)
            ->postJson('/api/v1/conversations', ['recipient_id' => $a->id, 'body' => 'Yes, still available.'])
            ->assertStatus(201)
            ->json('data.id');

        $this->assertSame($first, $second);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_a_stranger_cannot_read_or_reply_to_someone_elses_conversation(): void
    {
        $a = $this->makeUser(['tenant']);
        $b = $this->makeUser(['property_manager']);
        $stranger = $this->makeUser(['tenant']);

        $conversationId = $this->actingAs($a)
            ->postJson('/api/v1/conversations', ['recipient_id' => $b->id, 'body' => 'Hello'])
            ->json('data.id');

        $this->actingAs($stranger)
            ->getJson("/api/v1/conversations/{$conversationId}")
            ->assertStatus(403);

        $this->actingAs($stranger)
            ->postJson("/api/v1/conversations/{$conversationId}/messages", ['body' => 'butting in'])
            ->assertStatus(403);
    }

    public function test_admin_can_read_but_not_reply_to_or_mark_read_someone_elses_conversation(): void
    {
        $a = $this->makeUser(['tenant']);
        $b = $this->makeUser(['property_manager']);
        $admin = $this->makeUser(['super_admin']);

        $conversationId = $this->actingAs($a)
            ->postJson('/api/v1/conversations', ['recipient_id' => $b->id, 'body' => 'Hello'])
            ->json('data.id');

        $this->actingAs($admin)
            ->getJson("/api/v1/conversations/{$conversationId}")
            ->assertOk();

        $this->actingAs($admin)
            ->postJson("/api/v1/conversations/{$conversationId}/messages", ['body' => 'butting in'])
            ->assertStatus(403);

        $this->actingAs($admin)
            ->postJson("/api/v1/conversations/{$conversationId}/read")
            ->assertStatus(403);
    }

    public function test_marking_read_only_affects_messages_from_the_other_participant(): void
    {
        $a = $this->makeUser(['tenant']);
        $b = $this->makeUser(['property_manager']);

        $conversationId = $this->actingAs($a)
            ->postJson('/api/v1/conversations', ['recipient_id' => $b->id, 'body' => 'Hello'])
            ->json('data.id');

        $this->actingAs($b)
            ->postJson("/api/v1/conversations/{$conversationId}/messages", ['body' => 'Hi there']);

        $this->actingAs($a)
            ->postJson("/api/v1/conversations/{$conversationId}/read")
            ->assertOk();

        // a's own message is untouched by a's own read receipt...
        $this->assertDatabaseHas('messages', ['conversation_id' => $conversationId, 'sender_id' => $a->id, 'read_at' => null]);
        // ...but b's message, which a just viewed, is now marked read.
        $bMessage = \App\Models\Message::where('conversation_id', $conversationId)->where('sender_id', $b->id)->first();
        $this->assertNotNull($bMessage->read_at);
    }

    /**
     * The 'different:sender_id' validation rule was a no-op — it compares against another
     * *input field* named sender_id, which the request never sends, so it always passed.
     * This pins down the real guard (an explicit comparison against the authenticated user).
     */
    public function test_a_user_cannot_start_a_conversation_with_themselves(): void
    {
        $pm = $this->makeUser(['property_manager']);

        $this->actingAs($pm)
            ->postJson('/api/v1/conversations', ['recipient_id' => $pm->id, 'body' => 'Hello me'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'cannot_message_self');
    }
}
