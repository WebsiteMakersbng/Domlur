<?php

namespace App\Services\Marketplace;

/**
 * Moderation aid, not a gate: flags text that looks like it carries a contact channel
 * (phone number, email, messaging link) so a reviewer sees it before approving. The
 * protected contact must only ever leave the platform through the paid reveal (slice 4).
 */
class ContactLeakDetector
{
    /**
     * @param  string|array<mixed>|null  ...$texts  strings, or a listing's attribute values: free-text fields are public too, so a
     *                                              phone number typed there is flagged. Numbers are skipped (prices would look like phones).
     * @return array<int, string> flag names found across all given values
     */
    public static function scan(mixed ...$texts): array
    {
        $strings = [];
        array_walk_recursive($texts, function ($v) use (&$strings) {
            if (is_string($v)) {
                $strings[] = $v;
            }
        });
        // " | " between values so digits from two separate fields never join into one fake phone number.
        $text = implode(' | ', array_filter($strings, fn ($t) => $t !== ''));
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
