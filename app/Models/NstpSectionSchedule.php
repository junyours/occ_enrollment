<?php

namespace App\Models;

use App\Models\Concerns\HasPublicClassId;
use App\Support\PublicClassId;
use Illuminate\Database\Eloquent\Model;

class NstpSectionSchedule extends Model
{
    use HasPublicClassId;

    /** Public class IDs look like "nstp_01jf…" (see App\Support\PublicClassId). */
    public const PUBLIC_ID_PREFIX = PublicClassId::NSTP_PREFIX;

    protected $table = 'nstp_section_schedules';

    protected $fillable = [
        'nstp_section_id',
        'faculty_id',
        'room_id',
        'day',
        'start_time',
        'end_time',
    ];

    protected $hidden = [
        'created_at',
        'updated_at'
    ];

    public function Instructor()
    {
        return $this->belongsTo(User::class, 'faculty_id');
    }

    public function Room()
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function studentSubjects()
    {
        return $this->hasMany(
            StudentSubjectNstpSchedule::class,
            'nstp_section_schedule_id'
        );
    }

    public function NstpSection()
    {
        return $this->belongsTo(NstpSection::class, 'nstp_section_id');
    }
}
