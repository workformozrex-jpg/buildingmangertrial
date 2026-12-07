<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line on a partner's ledger that is not a rent payment or an expense:
 * paid_in (partner put money in), payout (building paid the partner),
 * profit_share (share of a period's profit) or adjustment (signed correction).
 */
class PartnerEntry extends BaseModel
{
    public const TYPES = ['paid_in', 'payout', 'profit_share', 'adjustment'];

    protected $fillable = ['building_id', 'partner_id', 'entry_date', 'type', 'amount', 'bank_account_id', 'profit_run_id', 'mode', 'reference', 'description', 'created_by'];

    protected $casts = ['entry_date' => 'date', 'amount' => 'decimal:2'];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /** + means the building owes the partner more, - means the partner owes the building more. */
    public function signedAmount(): float
    {
        $a = (float) $this->amount;

        return $this->type === 'payout' ? -$a : $a;
    }
}
