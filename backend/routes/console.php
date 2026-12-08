<?php

use App\Support\EmailSchedule;
use Illuminate\Support\Facades\Schedule;

/*
| Automatic jobs. On the server add ONE cron entry:
|   * * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1
| The times are set in Settings → Emails → Schedule (Asia/Kolkata, see config/app.php timezone).
*/

// Rent invoices for every lease whose invoice day is today.
Schedule::command('invoices:generate')->dailyAt(EmailSchedule::time('invoice_run_time'))->withoutOverlapping();

// Overdue marking + upcoming / due / overdue reminders.
Schedule::command('rent:reminders')->dailyAt(EmailSchedule::time('reminder_run_time'))->withoutOverlapping();

// Rent increase intimations and lease-ending renewal notices.
Schedule::command('lease:notices')->dailyAt(EmailSchedule::time('notice_run_time'))->withoutOverlapping();
