<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Models\YearSectionSubjects;
use App\Models\Concerns\RequiresPasswordChange;
use App\Models\OAuth\Client as OAuthClient;
use Illuminate\Database\Eloquent\Concerns\HasRelationships;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasApiTokens, HasRelationships, RequiresPasswordChange;

    protected $fillable = [
        'user_id_no',
        'password',
        'user_role',
        'password_change',
        'email',
        'first_login_at',
        'serial_number',
        'active'
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'temporary_password_at' => 'datetime',
    ];

    public function activityLogIdentity(): array
    {
        $information = $this->relationLoaded('information')
            ? $this->getRelation('information')
            : $this->information()->first(['user_id', 'first_name', 'middle_name', 'last_name']);
        $parts = array_map(fn ($part) => trim((string) $part), [
            $information?->first_name, $information?->middle_name, $information?->last_name,
        ]);
        $name = implode(' ', array_filter($parts, fn ($part) => $part !== ''));

        return [
            'id' => $this->id,
            'name' => $name ?: ($this->user_id_no ?: 'User #'.$this->id),
            'user_id_no' => $this->user_id_no,
            'user_role' => $this->user_role,
        ];
    }

    public function username()
    {
        return 'user_id_no';
    }

    public function Faculty()
    {
        return $this->hasOne(Faculty::class, 'faculty_id');
    }

    public function InstructorInfo()
    {
        return $this->hasOne(UserInformation::class, 'user_id');
    }

    public function Student()
    {
        return $this->hasOne(Student::class, 'student_id');
    }

    public function UserInformation()
    {
        return $this->hasOne(UserInformation::class, 'user_id');
    }


    public function EvaluatorInformation()
    {
        return $this->hasOne(UserInformation::class, 'user_id');
    }

    public function InstructorInformation()
    {
        return $this->hasOne(UserInformation::class, 'user_id');
    }

    public function StudentInformation()
    {
        return $this->hasOne(UserInformation::class, 'user_id');
    }

    public function Schedules()
    {
        return $this->hasMany(YearSectionSubjects::class, 'faculty_id');
    }

    public function StudentAttendance()
    {
        return $this->hasMany(StudentAttendance::class, 'student_id');
    }

    public function information()
    {
        return $this->hasOne(UserInformation::class, 'user_id');
    }
    public function yearSectionSubjects()
    {
        return $this->hasMany(YearSectionSubjects::class, 'faculty_id');
    }

    public function Enrollments()
    {
        return $this->hasMany(EnrolledStudent::class, 'student_id');
    }

    public function Parent()
    {
        return $this->hasOne(UserParents::class, 'user_id');
    }

    public function billingAccounts()
    {
        return $this->hasMany(BillingAccount::class, 'student_id');
    }


    public function NstpSectionSchedule()
    {
        return $this->hasMany(NstpSectionSchedule::class, 'faculty_id');
    }

    public function gradeSubmissions()
    {
        return $this->hasManyDeep(
            NstpGradeSubmission::class,
            [NstpSectionSchedule::class, NstpSection::class]
        );
    }

    public function presentAddress()
    {
        // Make sure the class name matches what you provided earlier
        return $this->hasOne(UserPresentAddress::class, 'user_id');
    }

    public function parents()
    {
        return $this->hasOne(UserParents::class, 'user_id');
    }

    public function preliminaryEducation()
    {
        return $this->hasOne(PreliminaryEducation::class, 'user_id');
    }

    /**
     * School apps this person may manage on the "My apps" page.
     */
    public function maintainedOAuthClients()
    {
        return $this->belongsToMany(OAuthClient::class, 'oauth_client_maintainers', 'user_id', 'oauth_client_id')
            ->withTimestamps();
    }
}
