<?php

namespace App\Models;

class SecurityDeposit extends BaseModel
{
    protected $fillable = [
        'tenant_id', 'amount', 'received_on', 'mode', 'reference', 'deductions',
        'refund_amount', 'refunded_on', 'status',
    ];

    protected $casts = [
        'received_on' => 'date',
        'refunded_on' => 'date',
        'deductions' => 'array',
        'amount' => 'decimal:2',
        'refund_amount' => 'decimal:2',
    ];

    protected $appends = ['total_deductions'];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function getTotalDeductionsAttribute(): float
    {
        return (float) collect($this->deductions ?? [])->sum('amount');
    }
}
