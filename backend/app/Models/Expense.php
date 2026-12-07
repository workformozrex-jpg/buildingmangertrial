<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Expense extends BaseModel
{
    protected $fillable = [
        'building_id', 'office_id', 'vendor_id', 'expense_date', 'description', 'amount', 'gst_amount',
        'payment_status', 'payment_mode', 'bank_account_id', 'partner_id', 'created_by',
    ];

    protected $casts = ['expense_date' => 'date', 'amount' => 'decimal:2', 'gst_amount' => 'decimal:2'];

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
