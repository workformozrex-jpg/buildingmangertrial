<?php

namespace App\Support;

use App\Models\Setting;

/** When each automatic email goes out (Settings → Emails → Schedule). Stored in settings 'email_schedule'. */
class EmailSchedule
{
    public const DEFAULTS = [
        'invoice_run_time' => '06:00',      // monthly invoices are created (and emailed) at this time on each lease's invoice day
        'invoice_auto_email' => true,       // email new invoices straight away (buildings can also turn this off)
        'reminder_run_time' => '06:30',
        'reminders_on' => true,
        'reminder_before_days' => [5, 1],   // days before the due date
        'reminder_due_today' => true,
        'reminder_after_days' => [1, 7, 15], // days after the grace period
        'copy_managers_after' => 15,         // copy building managers on overdue reminders from this day (0 = never)
        'notice_run_time' => '07:00',
        'increase_on' => true,
        'increase_days_before' => 60,        // rent increase intimation, days before the escalation date
        'expiry_on' => true,
        'expiry_days_before' => 60,          // lease ending / renewal notice, days before the lease end
        'renewal_increase_pct' => 5,         // proposed increase on renewal when the lease has no escalation %
    ];

    public static function get(): array
    {
        $saved = Setting::getValue('email_schedule', []) ?? [];

        return array_merge(self::DEFAULTS, array_intersect_key($saved, self::DEFAULTS));
    }

    /** Safe for routes/console.php (database may not be ready yet). */
    public static function time(string $key): string
    {
        try {
            $t = self::get()[$key] ?? self::DEFAULTS[$key];
        } catch (\Throwable) {
            $t = self::DEFAULTS[$key];
        }

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $t) ? $t : self::DEFAULTS[$key];
    }

    public static function rules(): array
    {
        $time = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

        return [
            'invoice_run_time' => $time, 'reminder_run_time' => $time, 'notice_run_time' => $time,
            'invoice_auto_email' => 'required|boolean', 'reminders_on' => 'required|boolean', 'reminder_due_today' => 'required|boolean',
            'reminder_before_days' => 'present|array|max:6', 'reminder_before_days.*' => 'integer|min:1|max:60',
            'reminder_after_days' => 'present|array|max:8', 'reminder_after_days.*' => 'integer|min:1|max:180',
            'copy_managers_after' => 'required|integer|min:0|max:180',
            'increase_on' => 'required|boolean', 'increase_days_before' => 'required|integer|min:1|max:180',
            'expiry_on' => 'required|boolean', 'expiry_days_before' => 'required|integer|min:1|max:180',
            'renewal_increase_pct' => 'required|integer|min:0|max:100',
        ];
    }
}
