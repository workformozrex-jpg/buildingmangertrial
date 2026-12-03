<?php

namespace App\Models;

class ElectricityBill extends BaseModel
{
    protected $fillable = [
        'tenant_id', 'office_id', 'billing_month', 'prev_reading', 'curr_reading', 'units', 'rate',
        'fixed_charges', 'amount', 'status', 'paid_on', 'invoice_id',
    ];

    protected $casts = [
        'billing_month' => 'date',
        'paid_on' => 'date',
        'prev_reading' => 'decimal:2',
        'curr_reading' => 'decimal:2',
        'units' => 'decimal:2',
        'rate' => 'decimal:2',
        'fixed_charges' => 'decimal:2',
        'amount' => 'decimal:2',
    ];

    public function office()
    {
        return $this->belongsTo(Office::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
}
