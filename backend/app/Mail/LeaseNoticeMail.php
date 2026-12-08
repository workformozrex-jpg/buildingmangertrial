<?php

namespace App\Mail;

use App\Support\Templates;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Rent increase intimation or lease-ending renewal notice, in the format set in Settings → Emails. */
class LeaseNoticeMail extends Mailable
{
    use Queueable;

    /** $kind: rent_increase | lease_expiry; $vars from LeaseNoticeService::vars() */
    public function __construct(public string $kind, public array $vars)
    {
    }

    private function tpl(): array
    {
        return Templates::get($this->kind === 'rent_increase' ? 'email_rent_increase' : 'email_lease_expiry');
    }

    public function subjectLine(): string
    {
        return Templates::render($this->tpl()['subject'], $this->vars);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    public function content(): Content
    {
        return new Content(view: 'emails.template', with: ['html' => Templates::toHtml(Templates::render($this->tpl()['body'], $this->vars))]);
    }
}
