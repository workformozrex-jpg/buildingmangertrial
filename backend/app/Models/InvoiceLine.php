<?php

namespace App\Models;

class InvoiceLine extends BaseModel
{
    public $timestamps = false;

    protected $fillable = ['invoice_id', 'type', 'description', 'sac_code', 'amount', 'gst_rate', 'gst_amount'];

    protected $casts = ['amount' => 'decimal:2', 'gst_rate' => 'decimal:2', 'gst_amount' => 'decimal:2'];
}
