<?php

namespace App\Models;

class SecurityDeposit extends BaseModel
{
    protected $fillable = [
        'tenant_id', 'amount', 'amount_received', 'received_on', 'mode', 'reference', 'deductions',
        'refund_amount', 'refunded_on', 'status',
    ];

    protected $casts = [
        'received_on' => 'date',
        'refunded_on' => 'date',
        'deductions' => 'array',
        'amount' => 'decimal:2',
        'amount_received' => 'decimal:2',
        'refund_amount' => 'decimal:2',
    ];

    protected $appends = ['total_deductions', 'balance_due'];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function receipts()
    {
        return $this->hasMany(DepositReceipt::class)->orderBy('received_on')->orderBy('id');
    }

    /** Deposit still to be received from the tenant. */
    public function getBalanceDueAttribute(): float
    {
        return round(max((float) $this->amount - (float) $this->amount_received, 0), 2);
    }

    public function recalculate(): void
    {
        $this->amount_received = round((float) $this->receipts()->sum('amount'), 2);
        $first = $this->receipts()->first();
        $this->received_on = $first?->received_on;
        $this->saveQuietly();
    }

    public function getTotalDeductionsAttribute(): float
    {
        return (float) collect($this->deductions ?? [])->sum('amount');
    }
}
