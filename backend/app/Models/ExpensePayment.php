<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One payment (full or part) against a maintenance bill. */
class ExpensePayment extends BaseModel
{
    protected $fillable = ['expense_id', 'paid_on', 'amount', 'mode', 'bank_account_id', 'partner_id', 'reference', 'notes', 'recorded_by'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'decimal:2'];

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** Who entered this payment (with created_at as when). */
    public function recorder(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
