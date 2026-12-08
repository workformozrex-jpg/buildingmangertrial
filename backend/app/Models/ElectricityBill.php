<?php

namespace App\Models;

class ElectricityBill extends BaseModel
{
    protected $fillable = [
        'tenant_id', 'office_id', 'billing_month', 'prev_reading', 'curr_reading', 'units', 'rate',
        'fixed_charges', 'amount', 'amount_paid', 'status', 'paid_on', 'invoice_id',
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
        'amount_paid' => 'decimal:2',
    ];

    protected $appends = ['balance'];

    public function getBalanceAttribute(): float
    {
        return $this->invoice_id ? 0.0 : round(max((float) $this->amount - (float) $this->amount_paid, 0), 2); // on a rent invoice: paid through the invoice
    }

    public function payments()
    {
        return $this->hasMany(ElectricityPayment::class)->orderBy('paid_on')->orderBy('id');
    }

    /** Unpaid / partly paid / paid from the payments (a bill on a rent invoice stays "invoiced"). */
    public function recalculate(): void
    {
        $paid = round((float) $this->payments()->sum('amount'), 2);
        $this->amount_paid = $paid;
        if (! $this->invoice_id) {
            $this->status = $paid <= 0 ? 'unpaid' : ($paid >= (float) $this->amount - 0.5 ? 'paid' : 'partly_paid');
            $last = $this->payments()->max('paid_on');
            $this->paid_on = $this->status === 'paid' ? $last : null;
        }
        $this->saveQuietly();
    }

    public function office()
    {
        return $this->belongsTo(Office::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
}
