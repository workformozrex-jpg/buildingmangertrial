<?php

namespace App\Models;

class Payment extends BaseModel
{
    protected $fillable = ['invoice_id', 'tenant_id', 'amount', 'tds_amount', 'paid_on', 'mode', 'reference', 'notes', 'recorded_by'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'decimal:2', 'tds_amount' => 'decimal:2'];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }
}
