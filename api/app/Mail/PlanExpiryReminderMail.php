<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PlanExpiryReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $heading, public string $body, public string $audience)
    {
    }

    public function build(): static
    {
        return $this->subject($this->heading)->view('mail.plan-expiry-reminder');
    }
}
