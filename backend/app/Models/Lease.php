<?php

namespace App\Models;

use Carbon\Carbon;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Lease extends BaseModel
{
    protected $fillable = [
        'tenant_id', 'start_date', 'end_date', 'move_out_date', 'lock_in_months', 'monthly_rent', 'cam_charge', 'min_electricity_charge',
        'gst_rate', 'rent_due_day', 'invoice_day', 'grace_days', 'late_fee_type', 'late_fee_value',
        'escalation_pct', 'escalation_every_months', 'tds_pct', 'notice_months', 'status',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'move_out_date' => 'date',
        'monthly_rent' => 'decimal:2',
        'cam_charge' => 'decimal:2',
        'gst_rate' => 'decimal:2',
        'late_fee_value' => 'decimal:2',
        'escalation_pct' => 'decimal:2',
        'tds_pct' => 'decimal:2',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function offices(): BelongsToMany
    {
        return $this->belongsToMany(Office::class);
    }

    /** Rent after escalations that have fallen due by $on. */
    public function currentRent(?Carbon $on = null): float
    {
        $on = $on ?? now();
        $rent = (float) $this->monthly_rent;
        if ($this->escalation_pct > 0 && $this->escalation_every_months > 0) {
            $months = (int) $this->start_date->diffInMonths($on);
            $steps = intdiv(max($months, 0), $this->escalation_every_months);
            $rent = $rent * pow(1 + $this->escalation_pct / 100, $steps);
        }

        return round($rent, 2);
    }

    /**
     * The next rent escalation within this lease after $from (today by default):
     * ['date' => Carbon, 'current' => rent before, 'new' => rent after], or null.
     */
    public function nextEscalation(?Carbon $from = null): ?array
    {
        $from = ($from ?? now())->copy()->startOfDay();
        if ($this->escalation_pct <= 0 || $this->escalation_every_months <= 0) {
            return null;
        }
        for ($k = 1; $k <= 50; $k++) {
            $date = $this->start_date->copy()->addMonthsNoOverflow($k * $this->escalation_every_months);
            if ($date->gt($this->end_date)) {
                return null;
            }
            if ($date->gte($from)) {
                return ['date' => $date, 'current' => $this->currentRent($date->copy()->subDay()), 'new' => $this->currentRent($date)];
            }
        }

        return null;
    }

    /** Day of month this lease is invoiced on (lease override, else building setting). */
    public function invoiceDay(): int
    {
        return min($this->invoice_day ?: $this->tenant->building->invoice_day ?: 1, 28);
    }

    /** The date the lease stops billing (move-out date if set, else end date). */
    public function lastBillableDate(): Carbon
    {
        return ($this->move_out_date ?? $this->end_date)->copy();
    }
}
