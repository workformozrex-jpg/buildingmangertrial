<?php

namespace App\Models;

/** One instalment of a security deposit received from the tenant. */
class DepositReceipt extends BaseModel
{
    protected $fillable = ['security_deposit_id', 'received_on', 'amount', 'mode', 'reference', 'recorded_by'];

    protected $casts = ['received_on' => 'date', 'amount' => 'decimal:2'];

    public function deposit()
    {
        return $this->belongsTo(SecurityDeposit::class, 'security_deposit_id');
    }

    /** Who entered this payment (with created_at as when). */
    public function recorder(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
