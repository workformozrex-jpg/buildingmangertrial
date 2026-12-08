<?php

namespace App\Console\Commands;

use App\Mail\RentReminderMail;
use App\Models\Invoice;
use App\Models\ReminderLog;
use App\Services\InvoiceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Daily: mark overdue invoices, then email tenants
 *  - 5 days and 1 day before the due date
 *  - on the due date
 *  - 1, 7 and 15 days after the grace period ends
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
                $daysToDue === 5 => ['upcoming_5', 'upcoming'],
                $daysToDue === 1 => ['upcoming_1', 'upcoming'],
                $daysToDue === 0 => ['due_today', 'due_today'],
                $daysPastGrace === 1 => ['overdue_1', 'overdue'],
                $daysPastGrace === 7 => ['overdue_7', 'overdue'],
                $daysPastGrace === 15 => ['overdue_15', 'overdue'],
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
            try {
                $mail = Mail::to($inv->tenant->email);
                $cc = $inv->tenant->ccEmails(); // tenant's other contact persons marked "copy on invoices"
                // From 15 days overdue, copy the building managers too.
                if ($logType === 'overdue_15') {
                    $cc = array_merge($cc, $inv->building->managers()->pluck('email')->all());
                }
                if ($cc) {
                    $mail->cc(array_values(array_unique($cc)));
                }
                $mail->send(new RentReminderMail($inv, $kind));
            } catch (\Throwable $e) {
                report($e);
                $ok = false;
            }

            ReminderLog::create([
                'type' => $logType, 'invoice_id' => $inv->id, 'tenant_id' => $inv->tenant_id,
                'channel' => 'email', 'sent_to' => $inv->tenant->email, 'status' => $ok ? 'sent' : 'failed',
            ]);
            $sent++;
        }

        $this->info("Reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
