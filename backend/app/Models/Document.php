<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Support\Facades\Crypt;

/** Any uploaded file: lease documents, ID proofs, bills, receipts. */
class Document extends BaseModel
{
    public const OWNER_TYPES = [
        'tenant' => Tenant::class,
        'contact' => Contact::class,
        'building' => Building::class,
        'expense' => Expense::class,
        'electricity_bill' => ElectricityBill::class,
    ];

    protected $fillable = [
        'documentable_type', 'documentable_id', 'doc_type', 'original_name', 'path', 'mime', 'size',
        'id_number', 'expiry_date', 'uploaded_by',
    ];

    protected $casts = ['expiry_date' => 'date'];

    protected $hidden = ['path', 'id_number'];

    protected $appends = ['id_number_masked'];

    public function setIdNumberAttribute(?string $value): void
    {
        $this->attributes['id_number'] = $value ? Crypt::encryptString($value) : null;
    }

    public function idNumberPlain(): ?string
    {
        try {
            return $this->attributes['id_number'] ? Crypt::decryptString($this->attributes['id_number']) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** e.g. XXXX XXXX 1234 */
    public function getIdNumberMaskedAttribute(): ?string
    {
        $plain = $this->idNumberPlain();
        if (! $plain) {
            return null;
        }
        $digits = preg_replace('/\s+/', '', $plain);

        return str_repeat('X', max(strlen($digits) - 4, 0)) . substr($digits, -4);
    }

    /** The model class this document belongs to, if any. */
    public function owner(): ?Model
    {
        $class = self::OWNER_TYPES[$this->documentable_type] ?? null;

        return $class ? $class::find($this->documentable_id) : null;
    }
}
