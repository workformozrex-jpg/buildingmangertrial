<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends BaseModel
{
    protected $fillable = [
        'building_id', 'lessor_id', 'tenant_id', 'lease_id', 'kind', 'invoice_no', 'period_start', 'period_end', 'issue_date',
        'due_date', 'subtotal', 'gst_amount', 'total', 'amount_paid', 'balance', 'status', 'is_auto',
        'sent_at', 'email_status', 'emailed_at', 'notes',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'issue_date' => 'date',
        'due_date' => 'date',
        'sent_at' => 'datetime',
        'emailed_at' => 'datetime',
        'is_auto' => 'boolean',
        'subtotal' => 'decimal:2',
        'gst_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'balance' => 'decimal:2',
    ];

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_on');
    }

    /** Recalculate totals from lines and payments, then set status. */
    public function recalculate(): self
    {
        $this->subtotal = round($this->lines()->sum('amount'), 2);
        $this->gst_amount = round($this->lines()->sum('gst_amount'), 2);
        $this->total = round($this->subtotal + $this->gst_amount);
        $paid = $this->payments()->reorder()->selectRaw('COALESCE(SUM(amount + tds_amount),0) s')->value('s');
        $this->amount_paid = round((float) $paid, 2);
        $this->balance = max(round($this->total - $this->amount_paid, 2), 0);

        if ($this->status !== 'cancelled' && $this->status !== 'draft') {
            if ($this->balance <= 0) {
                $this->status = 'paid';
            } elseif ($this->amount_paid > 0) {
                $this->status = 'partly_paid';
            } elseif ($this->isPastGrace()) {
                $this->status = 'overdue';
            } else {
                $this->status = 'sent';
            }
        }
        $this->save();

        return $this;
    }

    public function isPastGrace(): bool
    {
        $grace = $this->lease?->grace_days ?? 0;

        return now()->startOfDay()->gt($this->due_date->copy()->addDays($grace));
    }

    public function daysOverdue(): int
    {
        return max(0, (int) $this->due_date->diffInDays(now()->startOfDay(), false));
    }
}
