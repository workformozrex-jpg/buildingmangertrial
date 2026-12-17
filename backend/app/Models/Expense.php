<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Expense extends BaseModel
{
    protected $fillable = [
        'building_id', 'office_id', 'vendor_id', 'expense_date', 'description', 'amount', 'gst_amount', 'amount_paid',
        'payment_status', 'payment_mode', 'bank_account_id', 'partner_id', 'created_by',
        'approval_status', 'approved_by', 'approved_at', 'rejection_reason', 'pending_payment',
    ];

    protected $casts = ['expense_date' => 'date', 'amount' => 'decimal:2', 'gst_amount' => 'decimal:2', 'amount_paid' => 'decimal:2', 'approved_at' => 'datetime', 'pending_payment' => 'array'];

    /** Only approved expenses count in ledgers, reports and totals. */
    public function scopeApproved($q)
    {
        return $q->where('expenses.approval_status', 'approved');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    protected $appends = ['total', 'balance'];

    /** Bill total including GST. */
    public function getTotalAttribute(): float
    {
        return round((float) $this->amount + (float) $this->gst_amount, 2);
    }

    public function getBalanceAttribute(): float
    {
        return round(max($this->total - (float) $this->amount_paid, 0), 2);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ExpensePayment::class)->orderBy('paid_on')->orderBy('id');
    }

    /** Paid / partly paid / unpaid from the payments recorded. */
    public function recalculate(): void
    {
        $paid = round((float) $this->payments()->sum('amount'), 2);
        $this->amount_paid = $paid;
        $this->payment_status = $paid <= 0 ? 'unpaid' : ($paid >= $this->total - 0.5 ? 'paid' : 'partly_paid');
        $this->saveQuietly();
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'vendor_id');
    }

    /** Company bank account the expense was paid from. */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /** Partner who paid the expense from their own pocket. */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'documentable_id')->where('documentable_type', 'expense');
    }
}
