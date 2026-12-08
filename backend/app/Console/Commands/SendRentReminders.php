<?php

namespace App\Console\Commands;

use App\Mail\RentReminderMail;
use App\Models\Invoice;
use App\Models\ReminderLog;
use App\Services\InvoiceService;
use App\Support\EmailSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Daily: mark overdue invoices, then email tenants on the days set in Settings → Emails → Schedule
 * (by default 5 and 1 days before the due date, on the due date, and 1, 7 and 15 days after the grace period).
 * Each reminder is logged so it is never sent twice.
 */
class SendRentReminders extends Command
{
    protected $signature = 'rent:reminders';

    protected $description = 'Send upcoming, due-today and overdue rent reminders';

    public function handle(InvoiceService $service): int
    {
        $overdue = $service->markOverdue();
        $this->info("Marked overdue: {$overdue}");

        $cfg = EmailSchedule::get();
        if (! $cfg['reminders_on']) {
            $this->info('Reminders are turned off in Settings → Emails.');

            return self::SUCCESS;
        }
        $before = array_map('intval', $cfg['reminder_before_days']);
        $after = array_map('intval', $cfg['reminder_after_days']);
        $today = now()->startOfDay();
        $sent = 0;

        $open = Invoice::with(['tenant', 'building', 'lease'])
            ->whereIn('status', ['sent', 'partly_paid', 'overdue'])
            ->where('balance', '>', 0)
            ->get();

        foreach ($open as $inv) {
            $daysToDue = (int) $today->diffInDays($inv->due_date, false); // positive = in future
            $grace = $inv->lease?->grace_days ?? 0;
            $daysPastGrace = -$daysToDue - $grace;

            $type = match (true) {
                $daysToDue > 0 && in_array($daysToDue, $before, true) => ['upcoming_'.$daysToDue, 'upcoming'],
                $daysToDue === 0 && $cfg['reminder_due_today'] => ['due_today', 'due_today'],
                $daysPastGrace > 0 && in_array($daysPastGrace, $after, true) => ['overdue_'.$daysPastGrace, 'overdue'],
                default => null,
            };
            if (! $type) {
                continue;
            }
            [$logType, $kind] = $type;

            if (ReminderLog::where('type', $logType)->where('invoice_id', $inv->id)->exists()) {
                continue;
            }

            $ok = true;
            $mailable = null;
            try {
                $mail = Mail::to($inv->tenant->email);
                $cc = $inv->tenant->ccEmails(); // tenant's other contact persons marked "copy on invoices"
                // From the set number of days overdue, copy the building managers too.
                if ($kind === 'overdue' && $cfg['copy_managers_after'] > 0 && $daysPastGrace >= $cfg['copy_managers_after']) {
                    $cc = array_merge($cc, $inv->building->managers()->pluck('email')->all());
                }
                if ($cc) {
                    $mail->cc(array_values(array_unique($cc)));
                }
                $mail->send($mailable = new RentReminderMail($inv, $kind));
            } catch (\Throwable $e) {
                report($e);
                $ok = false;
            }

            ReminderLog::create([
                'type' => $logType, 'invoice_id' => $inv->id, 'tenant_id' => $inv->tenant_id, 'channel' => 'email', 'sent_to' => $inv->tenant->email,
                'subject' => ($mailable ?? new RentReminderMail($inv, $kind))->subjectLine(), 'status' => $ok ? 'sent' : 'failed',
            ]);
            $sent++;
        }

        $this->info("Reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
