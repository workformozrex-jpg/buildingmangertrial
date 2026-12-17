<?php

namespace App\Models;

class Payment extends BaseModel
{
    protected $fillable = ['invoice_id', 'tenant_id', 'amount', 'tds_amount', 'paid_on', 'mode', 'bank_account_id', 'partner_id', 'reference', 'notes', 'recorded_by'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'decimal:2', 'tds_amount' => 'decimal:2'];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    /** Company bank account the money went into (null if a partner took it). */
    public function bankAccount()
    {
        return $this->belongsTo(BankAccount::class);
    }

    /** Partner who took the money personally. */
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
