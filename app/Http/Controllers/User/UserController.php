<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Mail\FacultyCredentialsMail;
use App\Mail\StudentCredentialsMail;
use App\Models\EnrolledStudent;
use App\Models\Faculty;
use App\Models\SchoolYear;
use App\Models\User;
use App\Models\UserInformation;
use App\Models\UserParents;
use App\Models\UserPresentAddress;
use App\Services\EnrollmentSemester;
use App\Services\OwnDepartment;
use App\Support\PersonName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class UserController extends Controller
{
    public function viewFaculty(Request $request)
    {
        $userId = Auth::id();

        $user = User::where('id', '=', $userId)->first();

        if ($user->user_role == 'registrar') {

            $faculties = Faculty::select(
                'users.id',
                'user_id_no',
                'email_address',
                'user_information.first_name',
                'user_information.middle_name',
                'user_information.last_name',
                'user_role',
                'department_name_abbreviation',
                'faculty.active'
            )->when($request->search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('first_name', 'like', '%' . $search . '%')
                        ->orWhere('last_name', 'like', '%' . $search . '%')
                        ->orWhere('email', 'like', '%' . $search . '%')
                        ->orWhere('user_id_no', 'like', '%' . $search . '%');
                });
            })
                ->join('users', 'users.id', '=', 'faculty.faculty_id')
                ->leftJoin('user_information', 'user_information.user_id', '=', 'users.id')
                // Those the GenEd coordinator added have no department.
                ->leftJoin('department', 'department.id', '=', 'faculty.department_id')
                ->orderBy('user_id_no', 'desc')
                ->paginate(10) // paginate with 10 students per page
                ->withQueryString(); // preserve query params like ?page=

            return Inertia::render('UserManagement/FacultyList', [
                'faculties' => $faculties,
                'filters' => $request->only(['search'])
            ]);
        } elseif ($user->user_role == 'program_head') {
            $phInfo = Faculty::where('faculty_id', '=', $userId)->first();

            $faculties = Faculty::select(
                'users.id',
                'user_id_no',
                'user_role',
                'email_address',
                'user_information.first_name',
                'user_information.middle_name',
                'user_information.last_name',
                'department_name_abbreviation',
                'faculty.active'
            )->when($request->search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('first_name', 'like', '%' . $search . '%')
                        ->orWhere('last_name', 'like', '%' . $search . '%')
                        ->orWhere('email', 'like', '%' . $search . '%')
                        ->orWhere('user_id_no', 'like', '%' . $search . '%');
                });
            })
                ->join('users', 'users.id', '=', 'faculty.faculty_id')
                ->leftJoin('user_information', 'user_information.user_id', '=', 'users.id')
                ->join('department', 'department.id', '=', 'faculty.department_id')
                ->where('department_id', '=', $phInfo->department_id)
                ->orderBy('user_id_no', 'desc')
                ->paginate(10) // paginate with 10 students per page
                ->withQueryString(); // preserve query params like ?page=

            return Inertia::render('UserManagement/FacultyList', [
                'faculties' => $faculties,
                'filters' => $request->only(['search'])
            ]);
        }
    }

    public function updateActiveStatus(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
            'active' => 'required|boolean',
        ]);

        $person = $this->personInOwnDepartment($request->id);

        Faculty::where('faculty_id', $person->id)->update(['active' => $request->active]);

        return back();
    }

    public function updateRole(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
            'user_role' => 'required|string|in:faculty,evaluator',
        ]);

        $person = $this->personInOwnDepartment($request->id);
        $this->ensureInstructorOrEvaluator($person);

        // Saved on the model, not with a query, so AppServiceProvider also ends their sign-ins to
        // the school apps they no longer qualify for.
        $person->update(['user_role' => $request->user_role]);

        return back();
    }

    /**
     * Someone in the signed-in program head's own department: the people on their Faculty List,
     * and nobody else. For the GenEd coordinator, someone of the GenEd faculty. Those keep their
     * department to go back to, but until then they are not its program head's to manage.
     */
    private function personInOwnDepartment($id): User
    {
        if (Auth::user()->user_role === 'gened_coordinator') {
            return User::where('user_role', 'gened_faculty')->find($id)
                ?? throw ValidationException::withMessages(['id' => 'This person is not in the GenEd faculty.']);
        }

        $departmentId = Faculty::where('faculty_id', Auth::id())->value('department_id');

        // Without a department there is nobody to manage, not everybody else without one.
        $person = $departmentId
            ? User::whereHas('Faculty', fn ($query) => $query->where('department_id', $departmentId))->find($id)
            : null;

        if ($person?->user_role === 'gened_faculty') {
            throw ValidationException::withMessages(['id' => 'This person is in the GenEd faculty now. Only the GenEd coordinator can change their account.']);
        }

        return $person ?? throw ValidationException::withMessages(['id' => 'This person is not in your department.']);
    }

    /**
     * Program heads, the registrar and other offices can belong to a department too. Their
     * accounts are not a program head's to change.
     */
    private function ensureInstructorOrEvaluator(User $person): void
    {
        if (!in_array($person->user_role, ['faculty', 'evaluator'], true)) {
            throw ValidationException::withMessages(['id' => 'You can only change instructors and evaluators.']);
        }
    }

    /**
     * A program head edits, and so sees the details of, their own instructors and evaluators, and
     * themselves. The GenEd coordinator edits the GenEd faculty, and the registrar everyone.
     */
    private function ensureCanEditFaculty($id): void
    {
        $role = Auth::user()->user_role;

        if (!in_array($role, ['program_head', 'gened_coordinator'], true)) {
            return;
        }

        $person = $this->personInOwnDepartment($id);

        if ($role === 'program_head' && !$person->is(Auth::user())) {
            $this->ensureInstructorOrEvaluator($person);
        }
    }

    /**
     * Program heads find every student here, but see the email and contact number of their own
     * department's only.
     */
    public function viewStudent(Request $request, OwnDepartment $ownDepartment, EnrollmentSemester $semesters)
    {
        $user = Auth::user();
        $ownContactsOnly = $user->user_role === 'program_head';

        $students = User::select(
            'users.id',
            'user_id_no',
            'email_address',
            'contact_number',
            'user_information.first_name',
            'user_information.middle_name',
            'user_information.last_name',
        )->when($request->search, function ($query, $search) use ($ownContactsOnly, $ownDepartment) {
            $query->where(function ($q) use ($search, $ownContactsOnly, $ownDepartment) {
                // Every word has to match, so "Juan Cruz" and "Cruz, Juan" find the same student.
                $q->where(function ($q) use ($search) {
                    foreach (preg_split('/[\s,.]+/', $search, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                        $q->whereAny(['first_name', 'middle_name', 'last_name', 'user_id_no'], 'like', '%' . $word . '%');
                    }
                });

                // Finding a student by an email that is hidden would still tell whose it is.
                $ownContactsOnly
                    ? $q->orWhereIn('users.id', $ownDepartment->studentIds(
                        User::where('user_role', 'student')->where('email', 'like', '%' . $search . '%')->pluck('id')
                    ))
                    : $q->orWhere('email', 'like', '%' . $search . '%');
            });
        })
            ->leftJoin('user_information', 'user_information.user_id', '=', 'users.id')
            ->where('users.user_role', '=', 'student')
            ->orderBy('user_id_no', 'desc')
            ->paginate(10) // paginate with 10 students per page
            ->withQueryString(); // preserve query params like ?page=

        if ($ownContactsOnly) {
            $own = $ownDepartment->studentIds($students->pluck('id'));
            $students->reject(fn ($student) => $own->contains($student->id))
                ->each(fn ($student) => $student->forceFill([
                    'email_address' => null, 'contact_number' => null, 'contacts_hidden' => true,
                ]));
        }

        return match ($user->user_role) {
            'registrar' =>  Inertia::render('UserManagement/StudentList', [
                'students' => $students,
                'filters' => $request->only(['search']),
                'newStudentSemester' => optional($semesters->forNewStudent(), fn ($semester) => $semesters->describe($semester)),
            ]),
            'program_head' => Inertia::render('ProgramHead/StudentList/Index', [
                'students' => $students,
                'filters' => $request->only(['search'])
            ]),
            default => abort(403),
        };
    }

    public function getStudents(Request $request)
    {
        $students = User::select(
            'users.id',
            'user_id_no',
            'email_address',
            'contact_number',
            'serial_number',
            'user_information.first_name',
            'user_information.middle_name',
            'user_information.last_name',
        )->when($request->search, function ($query, $search) {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', '%' . $search . '%')
                    ->orWhere('last_name', 'like', '%' . $search . '%')
                    ->orWhere('email', 'like', '%' . $search . '%')
                    ->orWhere('user_id_no', 'like', '%' . $search . '%')
                    ->orWhere('serial_number', 'like', '%' . $search . '%');
            });
        })
            ->leftJoin('user_information', 'user_information.user_id', '=', 'users.id')
            ->where('users.user_role', '=', 'student')
            ->orderBy('user_id_no', 'desc')
            ->paginate(10) // paginate with 10 students per page
            ->withQueryString(); // preserve query params like ?page=

        return response()->json($students, 200);
    }

    public function viewNotEnrolledList(Request $request)
    {
        return Inertia::render('UserManagement/NotEnrolled/Index');
    }

    public function getNotEnrolledList(Request $request)
    {

        $search = $request->query('search', '');

        return User::whereDoesntHave('Enrollments')
            ->select(
                'users.id',
                'users.user_id_no',
                'user_information.first_name',
                'user_information.last_name',
                'user_information.middle_name',
                'user_information.contact_number',
                'users.email',
            )
            ->where('user_role', 'student')
            ->whereRaw("CAST(SUBSTRING_INDEX(user_id_no, '-', 1) AS UNSIGNED) >= ?", [2025])
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->when(!empty($search), function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('users.user_id_no', 'like', '%' . $search . '%')
                        ->orWhere('user_information.first_name', 'like', '%' . $search . '%')
                        ->orWhere('user_information.last_name', 'like', '%' . $search . '%');
                });
            })
            ->paginate(10);
    }

    public function destroyNotEnrolledStudent(Request $request)
    {
        $request->validate([
            'studentId' => 'required|exists:users,id'
        ]);

        $studentId = $request->studentId;

        $hasRecord = EnrolledStudent::where('student_id', $studentId)
            ->exists();

        if ($hasRecord) {
            return response()->json([
                'message' => 'Student has enrollment record!'
            ], 422);
        }

        DB::transaction(function () use ($studentId) {

            UserInformation::where('user_id', $studentId)->delete();

            UserPresentAddress::where('user_id', $studentId)->delete();

            UserParents::where('user_id', $studentId)->delete();

            User::where('id', $studentId)->delete();
        });

        return response()->json([
            'message' => 'Student deleted successfully'
        ]);
    }

    /**
     * A student's name and ID number. The registrar, who edits students, also gets their
     * personal details. Program heads and evaluators only need to see whose grades they opened
     * in Student Grades, which finds the students of every department.
     */
    public function studentInfo($id)
    {
        $personalDetails = Auth::user()->user_role === 'registrar'
            ? ['gender', 'birthday', 'contact_number', 'email_address', 'present_address', 'zip_code']
            : [];

        $student = User::select([
            'users.id',
            'user_id_no',
            'user_id',
            'first_name',
            'last_name',
            'middle_name',
            ...$personalDetails,
        ])
            ->where('user_id_no', '=', $id)
            ->join('user_information', 'users.id', 'user_information.user_id')
            ->first();

        return response()->json($student, 200);
    }

    /** Everything the Edit Faculty form shows, for those who may edit this person. */
    public function facultyInfo($id)
    {
        $faculty = User::select(
            'users.id',
            'user_id_no',
            'user_id',
            'first_name',
            'last_name',
            'middle_name',
            'post_nominals',
            'gender',
            'birthday',
            'contact_number',
            'email_address',
            'present_address',
            'zip_code',
            'department_id'
        )
            ->where('user_id_no', '=', $id)
            ->join('user_information', 'users.id', 'user_information.user_id')
            ->join('faculty', 'users.id', 'faculty.faculty_id')
            ->first();

        $this->ensureCanEditFaculty($faculty?->id);

        return response()->json($faculty, 200);
    }

    public function departmentFaculties($id)
    {
        $data = Faculty::where('department_id', '=', $id)
            ->select('users.id', 'first_name', 'middle_name', 'last_name', 'user_role')
            ->join('users', 'users.id', '=', 'faculty.faculty_id')
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->orderBy('last_name', 'ASC')
            ->get();

        return response()->json($data, 200);
    }

    public function assignDeptHead($deptID, $facID)
    {
        User::where('user_role', '=', 'program_head')
            ->where('department_id', '=', $deptID)
            ->join('faculty', 'users.id', '=', 'faculty.faculty_id')
            ->update(['user_role' => 'faculty']);

        User::where('id', '=', $facID)
            ->update(['user_role' => 'program_head']);

        return response()->json(['message' => 'success']);
    }

    /**
     * Takes a program head off a department without naming a new one. As when they are replaced
     * (assignDeptHead), they go back to being an instructor: the account, its department and
     * everything it recorded stay.
     */
    public function removeDeptHead($deptID, $facID)
    {
        $head = User::where('id', '=', $facID)
            ->where('user_role', '=', 'program_head')
            ->whereHas('Faculty', fn ($query) => $query->where('department_id', '=', $deptID))
            ->first();

        // The page can be out of date: someone else already removed or replaced them.
        if (!$head) {
            return response()->json(['message' => 'This person is no longer the program head of this department.'], 409);
        }

        // Saved on the model, not with a query, so AppServiceProvider also ends their sign-ins to
        // the school apps that only let program heads in.
        $head->update(['user_role' => 'faculty']);

        return response()->json(['message' => 'success']);
    }

    public function students()
    {
        $data = User::select(
            'users.id',
            'user_id_no',
            'email_address',
            'contact_number',
            'user_information.first_name',
            'user_information.middle_name',
            'user_information.last_name',
        )
            ->leftJoin('user_information', 'user_information.user_id', '=', 'users.id')
            ->where('users.user_role', '=', 'student')
            ->orderBy('user_id_no', 'desc')
            ->get();

        return response()->json($data, 200);
    }

    public function addStudent(Request $request, EnrollmentSemester $semesters)
    {
        $studentExist = UserInformation::where('first_name', '=', $request->first_name)
            ->where('last_name', '=', $request->last_name)
            ->join('users', 'users.id', '=', 'user_information.user_id')
            ->where('user_role', '=', 'student')
            ->first();

        if ($studentExist) {
            return back()->withErrors([
                'student' => 'Student already exists.',
            ]);
        }

        $emailExist = user::where('email', '=', $request->email_address)
            ->first();

        if ($emailExist) {
            return back()->withErrors([
                'email' => 'The email address is already registered.',
            ]);
        }

        $schoolYear = $semesters->forNewStudent($request->integer('school_year_id'));

        if (!$schoolYear) {
            return back()->withErrors([
                'school_year' => "A student ID number cannot be created right now because enrollment is not currently open.",
            ]);
        }

        $studentID = $this->newStudentId($schoolYear);

        $password = $this->generateRandomPassword();

        $user = User::create([
            'user_id_no' => $studentID,
            'password' => Hash::make($password),
            'email' => $request->email_address,
            'user_role' => 'student',
        ]);

        UserInformation::create([
            'user_id' => $user->id,
            'first_name' => strtoupper($request->first_name),
            'last_name' => strtoupper($request->last_name),
            'middle_name' => strtoupper($request->middle_name),
            'gender' => $request->gender,
            'birthday' => $request->birthday,
            'contact_number' => $request->contact_number,
            'email_address' => $request->email_address,
            'present_address' => strtoupper($request->present_address),
            'zip_code' => $request->zip_code,
        ]);

        $student = [
            "first_name" => ucwords(strtolower($request->first_name)),
            "middle_name" => ucwords(strtolower($request->middle_name)),
            "last_name" => ucwords(strtolower($request->last_name)),
            "user_id_no" => $studentID
        ];

        if ($request->email_address) {
            Mail::to($request->email_address)->send(new StudentCredentialsMail($student, $password));
        }
    }

    public function editStudent(Request $request)
    {
        // Check if the user ID number already exists for another user
        $userIdExist = User::where('user_id_no', $request->user_id_no)
            ->whereNot('id', '=', $request->id)
            ->first();

        if ($userIdExist) {
            return back()->withErrors([
                'user_id_no' => 'ID number already exists.',
            ]);
        }

        $studentExist = UserInformation::where('first_name', '=', $request->first_name)
            ->where('last_name', '=', $request->last_name)
            ->whereNot('user_id', '=', $request->id)
            ->join('users', 'users.id', '=', 'user_information.user_id')
            ->where('user_role', '=', 'student')
            ->first();

        if ($studentExist) {
            return back()->withErrors([
                'student' => 'Student already exists.',
            ]);
        }

        $emailExist = user::where('email', '=', $request->email_address)
            ->whereNot('id', '=', $request->id)
            ->first();

        if ($emailExist) {
            return back()->withErrors([
                'email' => 'The email address is already registered.',
            ]);
        }

        User::where('id', '=', $request->id)
            ->update([
                'user_id_no' => $request->user_id_no,
                'email' => $request->email_address
            ]);

        UserInformation::where('user_id', '=', $request->id)
            ->update([
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'middle_name' => $request->middle_name,
                'gender' => $request->gender,
                'birthday' => $request->birthday,
                'contact_number' => $request->contact_number,
                'email_address' => $request->email_address,
                'present_address' => $request->present_address,
                'zip_code' => $request->zip_code,
            ]);
    }

    public function addFaculty(Request $request)
    {
        $request->validate(['post_nominals' => 'nullable|string|max:100']);

        $facultyExist = UserInformation::where('first_name', '=', $request->first_name)
            ->where('last_name', '=', $request->last_name)
            ->join('users', 'users.id', '=', 'user_information.user_id')
            ->whereNot('user_role', '=', 'student')
            ->first();

        if ($facultyExist) {
            return back()->withErrors([
                'faculty' => 'Faculty already exists.',
            ]);
        }

        $emailExist = user::where('email', '=', $request->email_address)
            ->first();

        if ($emailExist) {
            return back()->withErrors([
                'email' => 'The email address is already registered.',
            ]);
        }

        $yearLastTwoDigits = date('y');

        do {
            $randomNumber = rand(0, 999);
            $randomNumberPadded = str_pad($randomNumber, 3, '0', STR_PAD_LEFT);
            $userId = "FAC-" . $yearLastTwoDigits . $randomNumberPadded;
            $userIdExist = User::where('user_id_no', $userId)->first();
        } while ($userIdExist);

        // Generate a random password
        $password = $this->generateRandomPassword();

        // The GenEd coordinator adds teachers to the GenEd faculty, which has no department.
        $isGened = Auth::user()->user_role === 'gened_coordinator';

        $user = User::create([
            'user_id_no' => $userId,
            'password' => Hash::make($password),
            'email' => $request->email_address,
            'user_role' => $isGened ? 'gened_faculty' : 'faculty',
        ]);

        UserInformation::create([
            'user_id' => $user->id,
            'password' => Hash::make($request->password),
            'user_role' => $request->user_role,
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'middle_name' => $request->middle_name,
            'post_nominals' => PersonName::postNominals($request->post_nominals),
            'gender' => $request->gender,
            'birthday' => $request->birthday,
            'contact_number' => $request->contact_number,
            'email_address' => $request->email_address,
            'present_address' => $request->present_address,
            'zip_code' => $request->zip_code,
        ]);

        $headID = Auth::id();

        $deptID = Faculty::where('faculty_id', '=', $headID)->first()?->department_id;

        Faculty::create([
            'faculty_id' => $user->id,
            'department_id' => $isGened ? null : ($request->department_id ? $request->department_id : $deptID),
        ]);

        $faculty = [
            "first_name" => ucwords(strtolower($request->first_name)),
            "middle_name" => ucwords(strtolower($request->middle_name)),
            "last_name" => ucwords(strtolower($request->last_name)),
            "user_id_no" => $userId
        ];

        if ($request->email_address) {
            Mail::to($request->email_address)->send(new FacultyCredentialsMail($faculty, $password));
        }
    }

    public function editFaculty(Request $request)
    {
        $isLimited = Auth::user()->user_role !== 'registrar';

        // The email here is where Forgot Password sends its code, so whoever can change it can
        // take over the account.
        if ($isLimited) {
            $request->validate(['id' => 'required|integer']);
        }
        $this->ensureCanEditFaculty($request->id);
        $request->validate(['post_nominals' => 'nullable|string|max:100']);

        $facultyExist = UserInformation::where('first_name', '=', $request->first_name)
            ->where('last_name', '=', $request->last_name)
            ->whereNot('user_id', '=', $request->id)
            ->join('users', 'users.id', '=', 'user_information.user_id')
            ->whereNot('user_role', '=', 'student')
            ->first();

        if ($facultyExist) {
            return back()->withErrors([
                'faculty' => 'Faculty already exists.',
            ]);
        }

        $emailExist = user::where('email', '=', $request->email_address)
            ->whereNot('id', '=', $request->id)
            ->first();

        if ($emailExist) {
            return back()->withErrors([
                'email' => 'The email address is already registered.',
            ]);
        }

        User::where('id', '=', $request->id)
            ->update([
                'email' => $request->email_address
            ]);

        UserInformation::where('user_id', '=', $request->id)
            ->update([
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'middle_name' => $request->middle_name,
                'post_nominals' => PersonName::postNominals($request->post_nominals),
                'gender' => $request->gender,
                'birthday' => $request->birthday,
                'contact_number' => $request->contact_number,
                'email_address' => $request->email_address,
                'present_address' => $request->present_address,
                'zip_code' => $request->zip_code,
            ]);

        // Only the registrar's form has a department to choose.
        if (!$isLimited) {
            Faculty::where('faculty_id', '=', $request->id)
                ->update([
                    'department_id' => $request->department_id,
                ]);
        }
    }

    private function generateRandomPassword()
    {
        $uppercase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $lowercase = 'abcdefghijklmnopqrstuvwxyz';
        $numbers = '0123456789';

        $password = $uppercase[random_int(0, strlen($uppercase) - 1)] .
            $lowercase[random_int(0, strlen($lowercase) - 1)] .
            $numbers[random_int(0, strlen($numbers) - 1)];

        $allCharacters = $uppercase . $lowercase . $numbers;
        for ($i = 3; $i < 8; $i++) {
            $password .= $allCharacters[random_int(0, strlen($allCharacters) - 1)];
        }

        return str_shuffle($password);
    }

    /**
     * An ID number like 2026-1-12345: the school year and semester the student starts in, and a
     * number that keeps counting through both. Two semesters can be open at once, so the ID that
     * sorts last may not have the highest number. Old students' IDs were typed by hand, so only
     * the numbers since last school year count.
     */
    private function newStudentId(SchoolYear $schoolYear): string
    {
        $highest = User::where('user_role', 'student')
            ->where('user_id_no', 'like', '____-_-_____')
            ->where('user_id_no', '>=', (string) ($schoolYear->start_year - 1))
            ->max(DB::raw('CAST(SUBSTR(user_id_no, 8) AS UNSIGNED)'));

        return "{$schoolYear->start_year}-{$schoolYear->semester_id}-" . str_pad((int) $highest + 1, 5, '0', STR_PAD_LEFT);
    }

    public function searchStudent(Request $request)
    {
        // 1. Grab the search key sent from your React frontend
        $key = $request->input('key');

        $students = User::join('user_information', 'users.id', '=', 'user_information.user_id')
            // It's best practice to specify the table name for each column to avoid "Ambiguous Column" SQL errors
            ->select(
                'users.id',
                'users.user_id_no',
                'user_information.first_name',
                'user_information.middle_name',
                'user_information.last_name'
            )
            ->where('users.user_role', 'student')
            // 2. Group the search logic inside a closure to protect the 'user_role' filter
            ->where(function ($query) use ($key) {
                $query->where('users.user_id_no', 'LIKE', "%{$key}%")
                    ->orWhere('user_information.first_name', 'LIKE', "%{$key}%")
                    ->orWhere('user_information.last_name', 'LIKE', "%{$key}%")

                    // 1. Allows searching exactly: "First Last" (e.g., "John Doe")
                    ->orWhereRaw("CONCAT(user_information.first_name, ' ', user_information.last_name) LIKE ?", ["%{$key}%"])

                    // 2. Allows searching exactly: "First M. Last" (e.g., "John D. Doe")
                    ->orWhereRaw("CONCAT(user_information.first_name, ' ', SUBSTRING(user_information.middle_name, 1, 1), '. ', user_information.last_name) LIKE ?", ["%{$key}%"]);
            })
            // 3. Limit to a maximum of 10 results
            ->take(20)
            ->get();

        return response()->json($students);
    }
}
