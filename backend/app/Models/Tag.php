<?php

namespace App\Models;

class Tag extends BaseModel
{
    protected $fillable = ['name', 'color'];

    public function expenses()
    {
        return $this->belongsToMany(Expense::class);
    }
}
