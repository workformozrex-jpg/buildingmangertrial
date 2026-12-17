<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tenant extends BaseModel
{
    protected $fillable = [
        'building_id', 'company_id', 'moved_from_tenant_id', 'name', 'contact_person', 'email', 'phone', 'contacts', 'handover_items', 'handover_date', 'billing_address',
        'gstin', 'pan', 'is_interstate', 'status',
    ];

    protected $casts = ['is_interstate' => 'boolean', 'contacts' => 'array', 'handover_items' => 'array', 'handover_date' => 'date'];

    /** A notarised / signed rent agreement has been uploaded to the tenant's documents. */
    public function hasSignedAgreement(): bool
    {
        return $this->documents()->whereIn('doc_type', ['notarised_agreement', 'lease_agreement'])->exists();
    }

    /** Emails of extra contact persons who should get a copy of invoices and reminders. */
    public function ccEmails(): array
    {
        return collect($this->contacts ?? [])
            ->filter(fn ($c) => ! empty($c['cc_invoices']) && ! empty($c['email']))
            ->pluck('email')->reject(fn ($e) => strcasecmp($e, (string) $this->email) === 0)
            ->unique()->values()->all();
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function movedFrom(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'moved_from_tenant_id');
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    public function lease(): HasOne
    {
        // The current lease: newest one that is active or still being signed.
        return $this->hasOne(Lease::class)->ofMany(['id' => 'max'], fn ($q) => $q->whereIn('status', ['active', 'draft']));
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function electricityBills(): HasMany
    {
        return $this->hasMany(ElectricityBill::class);
    }

    public function deposit(): HasOne
    {
        return $this->hasOne(SecurityDeposit::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'documentable_id')->where('documentable_type', 'tenant');
    }

    /** Next rent due date (from the earliest unpaid invoice, or the next month's due day). */
    public function nextRentDue(bool $includeDrafts = true): ?array
    {
        $statuses = ['sent', 'partly_paid', 'overdue'];
        if ($includeDrafts) {
            $statuses[] = 'draft';
        }
        $open = $this->invoices()->whereIn('status', $statuses)->orderBy('due_date')->orderBy('id')->first();
        if ($open) {
            return ['date' => $open->due_date->toDateString(), 'amount' => (float) $open->balance, 'invoice_id' => $open->id];
        }
        $lease = $this->lease;
        if (! $lease || $lease->status !== 'active') {
            return null;
        }
        $day = min($lease->rent_due_day, 28);
        $date = now()->day <= $day ? now()->setDay($day) : now()->addMonthNoOverflow()->setDay($day);

        return ['date' => $date->toDateString(), 'amount' => $lease->currentRent() + (float) $lease->cam_charge, 'invoice_id' => null];
    }

    /** Lease, invoices with payments, electricity, deposit, documents and totals — used by the tenant page and the tenant portal. */
    public function detail(bool $includeDrafts = true): array
    {
        $this->load([
            'building:id,name,code,address,city,owner_name,bank_details,electricity_rate',
            'company:id,name',
            'movedFrom:id,name,building_id', 'movedFrom.building:id,name',
            'lease.offices:id,unit_no,floor,carpet_area,meter_no',
            'invoices' => fn ($q) => $q->orderByDesc('issue_date')->orderByDesc('id')->with('payments.recorder:id,name', 'payments.bankAccount:id,name', 'payments.partner:id,name'),
            'electricityBills' => fn ($q) => $q->orderByDesc('billing_month')->with('office:id,unit_no', 'payments.bankAccount:id,name', 'payments.partner:id,name', 'payments.recorder:id,name'),
            'deposit.receipts.recorder:id,name',
            'documents' => fn ($q) => $q->orderByDesc('created_at'),
        ]);

        $row = $this->toArray();
        $row['agreement_uploaded'] = $this->hasSignedAgreement();
        $row['next_due'] = $this->nextRentDue($includeDrafts);
        $row['current_rent'] = $this->lease ? $this->lease->currentRent() : null;
        $row['outstanding'] = (float) $this->invoices->whereIn('status', ['sent', 'partly_paid', 'overdue'])->sum('balance');
        $row['total_paid'] = (float) $this->invoices->sum('amount_paid');
        $row['moved_to'] = Tenant::where('moved_from_tenant_id', $this->id)->with('building:id,name')->first(['id', 'name', 'building_id']);

        return $row;
    }
}
