<?php

namespace App\Models;

/** One payment (full or part) against an electricity bill. */
class ElectricityPayment extends BaseModel
{
    protected $fillable = ['electricity_bill_id', 'paid_on', 'amount', 'mode', 'bank_account_id', 'partner_id', 'reference', 'recorded_by'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'decimal:2'];

    public function bill()
    {
        return $this->belongsTo(ElectricityBill::class, 'electricity_bill_id');
    }

    public function bankAccount()
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    /** Who entered this payment (with created_at as when). */
    public function recorder(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
