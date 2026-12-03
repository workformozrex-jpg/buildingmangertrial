<?php

use Illuminate\Support\Facades\Schedule;

/*
| Automatic jobs. On the server add ONE cron entry:
|   * * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1
*/

// Rent invoices for every lease whose invoice day is today (Asia/Kolkata, see config/app.php timezone).
Schedule::command('invoices:generate')->dailyAt('06:00')->withoutOverlapping();

// Overdue marking + upcoming / due / overdue reminders.
Schedule::command('rent:reminders')->dailyAt('06:30')->withoutOverlapping();
