<?php

namespace App\Services\Marketplace;

/**
 * Moderation aid, not a gate: flags text that looks like it carries a contact channel
 * (phone number, email, messaging link) so a reviewer sees it before approving. The
 * protected contact must only ever leave the platform through the paid reveal (slice 4).
 */
class ContactLeakDetector
{
    /** @return array<int, string> flag names found across all given strings */
    public static function scan(?string ...$texts): array
    {
        $text = implode("\n", array_filter($texts, fn ($t) => $t !== null && $t !== ''));
        $flags = [];

        // 8+ digits allowing spaces, dashes, dots, brackets and a leading +country code.
        if (preg_match('/(?<!\d)(?:\+?\d[\s\-.()]*){8,}(?!\d)/', $text)) {
            $flags[] = 'phone_number';
        }
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text)) {
            $flags[] = 'email_address';
        }
        if (preg_match('/\b(?:wa\.me|whatsapp\.com|t\.me|telegram\.me|signal\.me)\b/i', $text)) {
            $flags[] = 'messaging_link';
        }
        if (preg_match('~https?://|www\.~i', $text)) {
            $flags[] = 'external_link';
        }

        return $flags;
    }
}
