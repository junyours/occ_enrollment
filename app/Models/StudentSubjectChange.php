<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One save that changed an enrolled student's subjects. Only ever added (App\Services\SubjectChanges). */
class StudentSubjectChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['student_id', 'school_year_id', 'user_id', 'user_name', 'user_role', 'type', 'details'];

    protected $casts = ['details' => 'array'];
}
