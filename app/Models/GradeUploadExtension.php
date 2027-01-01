<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** More time for one teacher to enter and submit a period's grades (see App\Services\GradeUploadExtensions). */
class GradeUploadExtension extends Model
{
    protected $fillable = ['school_year_id', 'faculty_id', 'period', 'until', 'given_by'];

    protected $casts = ['until' => 'datetime'];
}
