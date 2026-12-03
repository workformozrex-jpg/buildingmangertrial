<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * All app models extend this so dates reach the React app in local time ("2026-12-01 00:00:00")
 * rather than UTC ISO strings, which would shift date-only values by a day in India (UTC+5:30).
 */
abstract class BaseModel extends Model
{
    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}
