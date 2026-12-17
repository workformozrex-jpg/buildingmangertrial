<?php

namespace App\Services;

use App\Mail\LeaseNoticeMail;
use App\Models\Lease;
use App\Models\ReminderLog;
use App\Support\EmailSchedule;
use App\Support\Money;
use App\Support\Templates;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;

/** Rent increase intimations and lease-ending renewal notices. */
class LeaseNoticeService
{
    /** What the notice is about: ['date' => Carbon, 'current' => float, 'new' => float, 'pct' => float] or null. */
    public function subject(Lease $lease, string $kind): ?array
    {
        if ($kind === 'rent_increase') {
            $e = $lease->nextEscalation();

            return $e ? $e + ['pct' => (float) $lease->escalation_pct] : null;
        }
        if ($lease->end_date->lt(now()->startOfDay()) || $lease->move_out_date) {
            return null;
        }
        $pct = (float) ($lease->escalation_pct > 0 ? $lease->escalation_pct : EmailSchedule::get()['renewal_increase_pct']);
        $current = $lease->currentRent($lease->end_date);

        return ['date' => $lease->end_date->copy(), 'current' => $current, 'new' => round($current * (1 + $pct / 100)), 'pct' => $pct];
    }

    /** The day the automatic notice goes out. */
    public function sendOn(Lease $lease, string $kind): ?Carbon
    {
        $s = $this->subject($lease, $kind);
        $cfg = EmailSchedule::get();
        $on = $kind === 'rent_increase' ? $cfg['increase_on'] : $cfg['expiry_on'];
        $days = $kind === 'rent_increase' ? $cfg['increase_days_before'] : $cfg['expiry_days_before'];

        return $s && $on ? $s['date']->copy()->subDays($days) : null;
    }

    public function vars(Lease $lease, string $kind): array
    {
        $lease->loadMissing(['tenant.building', 'offices']);
        $s = $this->subject($lease, $kind);
        abort_unless($s, 422, $kind === 'rent_increase' ? 'This lease has no rent increase coming up (set an escalation % in the lease).' : 'This lease has already ended or the tenant is moving out.');
        $t = $lease->tenant;
        $pct = rtrim(rtrim(number_format($s['pct'], 2), '0'), '.');
        $end = $lease->end_date;
        $replyBy = $end->copy()->subDays(30)->max(now()->addDays(7));

        return Templates::commonVars(\App\Support\Company::forBuilding($t->building)) + [
            'tenant_name' => $t->name,
            'contact_person' => $t->contact_person ?: 'Sir/Madam',
            'building' => $t->building->name,
            'offices' => $lease->offices->map(fn ($o) => trim(AgreementService::floorLabel($o->floor).' Office No. '.$o->unit_no))->implode(', ') ?: 'your office',
            'current_rent' => Money::whole($s['current']),
            'new_rent' => Money::whole($s['new']),
            'increase_pct' => $pct,
            'effective_date' => $kind === 'rent_increase' ? $s['date']->format('d.m.Y') : $end->copy()->addDay()->format('d.m.Y'),
            'effective_month' => ($kind === 'rent_increase' ? $s['date'] : $end->copy()->addDay())->format('F Y'),
            'lease_start' => $lease->start_date->format('d.m.Y'),
            'lease_end' => $end->format('d.m.Y'),
            'renewal_date' => $end->copy()->addDay()->format('d.m.Y'),
            'reply_by' => $replyBy->format('d.m.Y'),
        ];
    }

    /** Email the notice now; returns [ok, message]. */
    public function send(Lease $lease, string $kind): array
    {
        $vars = $this->vars($lease, $kind);
        $t = $lease->tenant;
        abort_unless($t->email, 422, 'This tenant has no email address.');
        $mail = new LeaseNoticeMail($kind, $vars);
        try {
            Mail::to($t->email)->cc($t->ccEmails())->send($mail);
            $ok = true;
        } catch (\Throwable $e) {
            report($e);
            $ok = false;
        }
        ReminderLog::record([
            'type' => $kind, 'tenant_id' => $t->id, 'lease_id' => $lease->id, 'ref_date' => $this->subject($lease, $kind)['date'],
            'sent_to' => $t->email, 'subject' => $mail->subjectLine(), 'status' => $ok ? 'sent' : 'failed',
        ]);

        return [$ok, $ok ? "Emailed to {$t->email}." : 'The email failed. Check the mail settings.'];
    }

    /** Daily job: send every notice whose day has come and that has not gone out yet for that date. */
    public function sendDue(): int
    {
        $sent = 0;
        $today = now()->startOfDay();
        Lease::with(['tenant.building', 'offices'])->where('status', 'active')->get()->each(function (Lease $lease) use ($today, &$sent) {
            if (! $lease->tenant?->email || $lease->tenant->status === 'vacated') {
                return;
            }
            foreach (['rent_increase', 'lease_expiry'] as $kind) {
                if ($kind === 'lease_expiry' && $lease->tenant->status === 'notice') {
                    continue; // already leaving
                }
                $on = $this->sendOn($lease, $kind);
                if (! $on || $on->gt($today)) {
                    continue;
                }
                $ref = $this->subject($lease, $kind)['date'];
                $done = ReminderLog::where('type', $kind)->where('lease_id', $lease->id)->whereDate('ref_date', $ref)->where('status', 'sent')->exists();
                if (! $done) {
                    $this->send($lease, $kind);
                    $sent++;
                }
            }
        });

        return $sent;
    }
}
