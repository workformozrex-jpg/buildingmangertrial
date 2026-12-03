<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RentReminderMail extends Mailable
{
    use Queueable;

    /** $kind: upcoming | due_today | overdue | manual */
    public function __construct(public Invoice $invoice, public string $kind)
    {
        $this->invoice->loadMissing(['tenant', 'building']);
    }

    public function envelope(): Envelope
    {
        $subject = match ($this->kind) {
            'due_today' => 'Rent due today',
            'overdue' => 'Rent overdue',
            default => 'Rent reminder',
        };

        return new Envelope(subject: "{$subject} — {$this->invoice->invoice_no}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.reminder');
    }
}
