<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Support\Money;
use App\Support\Templates;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The monthly invoice email in the company's format, e.g.
 * "Rent Invoice for December 2026 & Electricity Invoice for November 2026", with each invoice attached as a PDF.
 */
class InvoiceMail extends Mailable
{
    use Queueable;

    /** @var Invoice[] */
    public array $invoices;

    public function __construct(Invoice|array $invoices)
    {
        $this->invoices = is_array($invoices) ? array_values($invoices) : [$invoices];
        foreach ($this->invoices as $inv) {
            $inv->loadMissing(['tenant', 'building', 'lines']);
        }
    }

    /** "Rent Invoice for December 2026 & Electricity Invoice for November 2026" */
    public function what(): string
    {
        return collect($this->invoices)->map(function (Invoice $inv) {
            return match ($inv->kind) {
                'rent' => 'Rent Invoice for '.$inv->period_start?->format('F Y'),
                'electricity' => 'Electricity Invoice for '.self::months($inv),
                default => 'Invoice '.$inv->invoice_no,
            };
        })->implode(' & ');
    }

    private static function months(Invoice $inv): string
    {
        $a = $inv->period_start;
        $b = $inv->period_end;
        if (! $a) {
            return $inv->issue_date->format('F Y');
        }

        return $b && $a->format('Y-m') !== $b->format('Y-m') ? $a->format('F Y').' to '.$b->format('F Y') : $a->format('F Y');
    }

    /** Values for the {{placeholders}} of the invoice email format (Settings → Formats). */
    public function vars(): array
    {
        $t = $this->invoices[0]->tenant;
        $first = $this->invoices[0];

        return Templates::commonVars(\App\Support\Company::profile($first->lessor_id ?? $first->building?->lessor_id)) + [
            'what' => $this->what(),
            'invoice_list' => collect($this->invoices)->map(fn (Invoice $i) => $i->invoice_no.' — '.(['rent' => 'Rent', 'electricity' => 'Electricity'][$i->kind] ?? 'Invoice')
                .', '.$i->building->name.' — Rs. '.Money::whole($i->total).' — due '.$i->due_date?->format('d-m-Y'))->implode("\n"),
            'total' => Money::whole(collect($this->invoices)->sum('total')),
            'tenant_name' => $t->name,
            'contact_person' => $t->contact_person,
        ];
    }

    public function subjectLine(): string
    {
        return Templates::render(Templates::get('email_invoice')['subject'], $this->vars());
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    public function content(): Content
    {
        return new Content(view: 'emails.template', with: [
            'html' => Templates::toHtml(Templates::render(Templates::get('email_invoice')['body'], $this->vars())),
        ]);
    }

    public function attachments(): array
    {
        $service = app(InvoiceService::class);

        return array_map(fn (Invoice $inv) => Attachment::fromData(fn () => $service->pdf($inv), $service->pdfFilename($inv))->withMime('application/pdf'), $this->invoices);
    }
}
