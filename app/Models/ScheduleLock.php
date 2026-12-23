<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a department's program head can't change in one semester's schedules. */
class ScheduleLock extends Model
{
    protected $fillable = [
        'school_year_id',
        'department_id',
        'locked_parts',
        'updated_by',
    ];

    protected $casts = [
        'locked_parts' => 'array',
    ];
}
