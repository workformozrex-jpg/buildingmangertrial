<?php

namespace App\Models;

class ReminderLog extends BaseModel
{
    protected $fillable = ['type', 'invoice_id', 'tenant_id', 'channel', 'sent_to', 'status'];
}
