<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Whether a department's program head can change one semester's schedules, and the parts they can't. */
class ScheduleLock extends Model
{
    protected $fillable = [
        'school_year_id',
        'department_id',
        'is_open',
        'locked_parts',
        'updated_by',
    ];

    protected $attributes = [
        'locked_parts' => '[]',
    ];

    protected $casts = [
        'is_open' => 'boolean',
        'locked_parts' => 'array',
    ];
}
