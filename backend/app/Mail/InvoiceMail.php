<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InvoiceMail extends Mailable
{
    use Queueable;

    public function __construct(public Invoice $invoice)
    {
        $this->invoice->loadMissing(['tenant', 'building']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Invoice {$this->invoice->invoice_no} — {$this->invoice->building->name}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.invoice');
    }

    public function attachments(): array
    {
        $service = app(InvoiceService::class);

        return [
            Attachment::fromData(fn () => $service->pdf($this->invoice), $service->pdfFilename($this->invoice))
                ->withMime('application/pdf'),
        ];
    }
}
