<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Every email the app sends to a tenant (invoices, reminders, rent increase and lease notices). */
class ReminderLog extends BaseModel
{
    protected $fillable = ['type', 'invoice_id', 'tenant_id', 'lease_id', 'ref_date', 'channel', 'sent_to', 'subject', 'status', 'sent_by'];

    protected $casts = ['ref_date' => 'date'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** What kind of email this was, in words. */
    public function label(): string
    {
        return match (true) {
            $this->type === 'invoice' => 'Invoice email',
            $this->type === 'manual' => 'Reminder (sent by hand)',
            str_starts_with($this->type, 'upcoming') => 'Reminder — due soon',
            $this->type === 'due_today' => 'Reminder — due today',
            str_starts_with($this->type, 'overdue') => 'Reminder — overdue',
            $this->type === 'rent_increase' => 'Rent increase intimation',
            $this->type === 'lease_expiry' => 'Lease ending / renewal notice',
            default => ucfirst(str_replace('_', ' ', $this->type)),
        };
    }

    public static function record(array $data): self
    {
        return static::create($data + ['channel' => 'email', 'sent_by' => auth()->id()]);
    }
}
