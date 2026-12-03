<?php

namespace App\Models;

class OfficeStatusHistory extends BaseModel
{
    protected $table = 'office_status_history';

    public const UPDATED_AT = null;

    protected $fillable = ['office_id', 'from_status', 'to_status', 'changed_by', 'created_at'];

    public function user()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
