<?php

namespace App\Http\Controllers\Api;

use App\Mail\InvoiceMail;
use App\Mail\LeaseNoticeMail;
use App\Mail\RentReminderMail;
use App\Models\Lease;
use App\Models\ReminderLog;
use App\Models\Setting;
use App\Models\Tenant;
use App\Services\InvoiceService;
use App\Services\LeaseNoticeService;
use App\Support\EmailSchedule;
use App\Support\Money;
use App\Support\Templates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/** Settings → Emails (schedule + log) and the "send again" buttons. */
class EmailsController extends ApiController
{
    public function __construct(private LeaseNoticeService $notices, private InvoiceService $invoices)
    {
    }

    public function schedule(Request $request)
    {
        return ['schedule' => EmailSchedule::get(), 'defaults' => EmailSchedule::DEFAULTS, 'upcoming' => $this->upcoming($request)];
    }

    public function updateSchedule(Request $request)
    {
        $data = $request->validate(EmailSchedule::rules());
        foreach (['reminder_before_days', 'reminder_after_days'] as $k) {
            $data[$k] = array_values(array_unique(array_map('intval', $data[$k])));
            rsort($data[$k]);
            if ($k === 'reminder_after_days') {
                sort($data[$k]);
            }
        }
        Setting::put('email_schedule', $data);

        return $this->schedule($request);
    }

    /** Rent increase / renewal notices due in the next 90 days (or due and not yet sent). */
    private function upcoming(Request $request): array
    {
        $ids = $this->buildingIds($request);
        $out = [];
        Lease::with(['tenant.building', 'offices'])->where('status', 'active')
            ->whereHas('tenant', fn ($q) => $q->whereIn('building_id', $ids)->where('status', '!=', 'vacated'))
            ->get()->each(function (Lease $lease) use (&$out) {
                foreach (['rent_increase', 'lease_expiry'] as $kind) {
                    $s = $this->notices->subject($lease, $kind);
                    if (! $s || $s['date']->gt(now()->addDays(180))) {
                        continue;
                    }
                    $on = $this->notices->sendOn($lease, $kind);
                    $sent = ReminderLog::where('type', $kind)->where('lease_id', $lease->id)->whereDate('ref_date', $s['date'])->where('status', 'sent')->latest()->first();
                    $out[] = [
                        'kind' => $kind, 'tenant_id' => $lease->tenant_id, 'tenant' => $lease->tenant->name, 'building' => $lease->tenant->building->name,
                        'date' => $s['date']->toDateString(), 'send_on' => $on?->toDateString(), 'sent_at' => $sent?->created_at?->toDateTimeString(),
                        'current' => Money::whole($s['current']), 'new' => Money::whole($s['new']), 'pct' => $s['pct'],
                    ];
                }
            });
        usort($out, fn ($a, $b) => strcmp($a['date'], $b['date']));

        return $out;
    }

    /** Email log, newest first (Settings → Emails, or one tenant). */
    public function log(Request $request)
    {
        $q = ReminderLog::with(['invoice:id,invoice_no', 'sender:id,name'])
            ->whereHas('tenant', fn ($t) => $t->whereIn('building_id', $this->buildingIds($request)))
            ->latest('id');
        if ($request->filled('tenant_id')) {
            $q->where('tenant_id', $request->integer('tenant_id'));
        }
        $tenants = Tenant::with('building:id,name')->whereIn('id', (clone $q)->limit(300)->pluck('tenant_id'))->get()->keyBy('id');

        return $q->limit(300)->get()->map(fn (ReminderLog $l) => [
            'id' => $l->id, 'type' => $l->type, 'label' => $l->label(), 'subject' => $l->subject, 'sent_to' => $l->sent_to, 'status' => $l->status,
            'invoice_no' => $l->invoice?->invoice_no, 'tenant_id' => $l->tenant_id, 'tenant' => $tenants[$l->tenant_id]->name ?? '',
            'building' => $tenants[$l->tenant_id]->building->name ?? '', 'sent_by' => $l->sender?->name ?? 'Automatic', 'at' => $l->created_at?->toDateTimeString(),
            'resend' => $this->canResend($l),
        ]);
    }

    private function canResend(ReminderLog $l): bool
    {
        if (in_array($l->type, ['rent_increase', 'lease_expiry'], true)) {
            return (bool) $l->lease_id;
        }

        return $l->invoice_id && $l->invoice && ! in_array($l->invoice->status ?? '', ['cancelled'], true);
    }

    /** Preview a lease notice for one tenant before sending. */
    public function previewNotice(Request $request, Tenant $tenant, string $kind)
    {
        $lease = $this->leaseOf($request, $tenant, $kind);
        $vars = $this->notices->vars($lease, $kind);
        $t = Templates::get($kind === 'rent_increase' ? 'email_rent_increase' : 'email_lease_expiry');
        $last = ReminderLog::where('type', $kind)->where('lease_id', $lease->id)->latest('id')->first();

        return ['subject' => Templates::render($t['subject'], $vars), 'body' => Templates::render($t['body'], $vars), 'to' => $tenant->email, 'cc' => $tenant->ccEmails(),
            'send_on' => $this->notices->sendOn($lease, $kind)?->toDateString(), 'last_sent' => $last?->created_at?->toDateTimeString()];
    }

    public function sendNotice(Request $request, Tenant $tenant, string $kind)
    {
        [$ok, $message] = $this->notices->send($this->leaseOf($request, $tenant, $kind), $kind);

        return ['sent' => $ok, 'message' => $message];
    }

    private function leaseOf(Request $request, Tenant $tenant, string $kind): Lease
    {
        abort_unless(in_array($kind, ['rent_increase', 'lease_expiry'], true), 404);
        $this->ensureBuilding($request, $tenant->building_id);
        $lease = $tenant->lease()->with(['tenant.building', 'offices'])->first();
        abort_unless($lease, 422, 'This tenant has no lease.');

        return $lease;
    }

    /** "Send again" from the email log: the same kind of email, with today's figures. */
    public function resend(Request $request, ReminderLog $log)
    {
        $tenant = Tenant::findOrFail($log->tenant_id);
        $this->ensureBuilding($request, $tenant->building_id);
        abort_unless($tenant->email, 422, 'This tenant has no email address.');

        if (in_array($log->type, ['rent_increase', 'lease_expiry'], true)) {
            $lease = Lease::with(['tenant.building', 'offices'])->findOrFail($log->lease_id);
            [$ok, $message] = $this->notices->send($lease, $log->type);

            return ['sent' => $ok, 'message' => $message];
        }

        $invoice = $log->invoice()->with(['tenant', 'building'])->firstOrFail();
        abort_if($invoice->status === 'cancelled', 422, 'This invoice is cancelled.');
        if ($log->type === 'invoice') {
            $ok = $this->invoices->send($invoice);

            return ['sent' => $ok, 'message' => $ok ? "Invoice emailed again to {$tenant->email}." : 'The email failed. Check the mail settings.'];
        }
        abort_if($invoice->balance <= 0, 422, 'This invoice is fully paid — no reminder needed.');
        $kind = match (true) {
            str_starts_with($log->type, 'upcoming') => 'upcoming',
            $log->type === 'due_today' => 'due_today',
            default => $invoice->due_date->isFuture() ? 'upcoming' : ($invoice->due_date->isToday() ? 'due_today' : 'overdue'),
        };
        $mail = new RentReminderMail($invoice, $kind);
        try {
            Mail::to($tenant->email)->cc($tenant->ccEmails())->send($mail);
            $ok = true;
        } catch (\Throwable $e) {
            report($e);
            $ok = false;
        }
        ReminderLog::record(['type' => 'manual', 'invoice_id' => $invoice->id, 'tenant_id' => $tenant->id, 'sent_to' => $tenant->email, 'subject' => $mail->subjectLine(), 'status' => $ok ? 'sent' : 'failed']);

        return ['sent' => $ok, 'message' => $ok ? "Reminder emailed again to {$tenant->email}." : 'The email failed. Check the mail settings.'];
    }
}
