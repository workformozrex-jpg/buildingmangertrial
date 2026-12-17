<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Support\Money;
use App\Support\Templates;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Rent reminder in the format set in Settings → Formats. */
class RentReminderMail extends Mailable
{
    use Queueable;

    /** $kind: upcoming | due_today | overdue | manual */
    public function __construct(public Invoice $invoice, public string $kind)
    {
        $this->invoice->loadMissing(['tenant', 'building']);
    }

    private function key(): string
    {
        return match ($this->kind) {
            'due_today' => 'email_reminder_due_today',
            'overdue' => 'email_reminder_overdue',
            default => 'email_reminder_upcoming',
        };
    }

    public function vars(): array
    {
        $i = $this->invoice;

        return Templates::commonVars(\App\Support\Company::profile($i->lessor_id ?? $i->building?->lessor_id)) + [
            'tenant_name' => $i->tenant->name,
            'contact_person' => $i->tenant->contact_person,
            'invoice_no' => $i->invoice_no,
            'due_date' => $i->due_date->format('d-m-Y'),
            'balance' => Money::whole($i->balance),
            'days_overdue' => (string) max($i->daysOverdue(), 0),
            'building' => $i->building->name,
        ];
    }

    public function subjectLine(): string
    {
        return Templates::render(Templates::get($this->key())['subject'], $this->vars());
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    public function content(): Content
    {
        return new Content(view: 'emails.template', with: [
            'html' => Templates::toHtml(Templates::render(Templates::get($this->key())['body'], $this->vars())),
        ]);
    }
}
