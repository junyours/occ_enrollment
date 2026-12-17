<?php

namespace App\Http\Middleware;

use App\Models\EnrolledStudent;
use App\Models\NstpSection;
use App\Models\StudentSubject;
use App\Models\StudentType;
use App\Models\User;
use App\Models\YearSection;
use App\Models\YearSectionSubjects;
use App\Services\NstpActivityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs what the NSTP director does outside the NSTP controllers: pages opened, searches, signing in and out,
 * their own account, and the enrollment actions shared with other roles.
 *
 * What is done on the NSTP pages themselves is logged where it happens (ComponentController, GradeController).
 */
class LogNstpDirectorActivity
{
    private const PAGES = [
        'nstp-director.dashboard' => 'the NSTP dashboard',
        'nstp-director.students' => 'the NSTP students list',
        'nstp-director.all-students' => 'the list of all students',
        'nstp-director.rooms-schedules' => 'the room schedules',
        'nstp-director.faculties-schedules' => 'the faculty schedules',
        'nstp-director.nstp-evaluators' => 'the NSTP evaluators list',
        'nstp-director.nstp-faculties' => 'the NSTP faculty list',
        'nstp-director.serial-numbering' => 'serial numbering',
        'submitted-grades' => 'the submitted grades',
        'settings' => 'the settings',
    ];

    /** Lists that are searched on another route than the page's own. */
    private const SEARCHES = [
        'nstp-director.faculty-data' => 'the NSTP faculty list',
        'student-list' => 'serial numbering',
        'search-student' => 'the students',
    ];

    /** The last search on each list since the last page opened, so paging and refreshing don't log it again. */
    private const SEARCHED = 'nstp_director_searched';

    public function __construct(private NstpActivityLog $log) {}

    public function handle(Request $request, Closure $next): Response
    {
        $director = $this->director();

        // Worked out first: signing out or deleting leaves nothing to name afterwards.
        $entry = !$request->isMethod('GET') || $request->routeIs('download.section.students')
            ? $this->action($request, $director)
            : null;
        $before = $director?->only('password', 'email');

        if ($entry && $request->routeIs('logout')) {
            $this->log->record(...$entry);

            return $next($request);
        }

        $response = $next($request);

        if (!$director && $request->isMethod('POST') && $request->is('login') && ($director = $this->director())) {
            $entry = ['account.signed_in', $director, 'signed in'];
        }

        // These can also answer without an error when nothing was changed, so look at the account itself.
        $field = ['account.password_changed' => 'password', 'account.email_changed' => 'email'][$entry[0] ?? ''] ?? null;
        if ($field && $director->fresh()?->$field === $before[$field]) {
            return $response;
        }

        if ($entry && $this->succeeded($request, $response)) {
            $this->log->record(...$entry);
        } elseif ($director && $this->openedPage($request, $response)) {
            $request->session()->forget(self::SEARCHED);
            $this->log->record('pages.viewed', $director, 'opened ' . $this->page($request), ['path' => $request->path()]);
        } elseif ($director && $request->isMethod('POST')) {
            $this->logSearch($request, $response, $director);
        }

        return $response;
    }

    private function director(): ?User
    {
        $user = Auth::user();

        return $user?->user_role === 'nstp_director' ? $user : null;
    }

    /** The log entry of an action that has no logging of its own, or null. */
    private function action(Request $request, ?User $director): ?array
    {
        if (!$director) {
            return null;
        }

        $route = $request->route();
        $enrolled = fn ($id) => EnrolledStudent::find($id)?->Student;
        $number = fn ($idNo) => User::where('user_id_no', $idNo)->first();
        // No such student means there was nothing to change.
        $about = fn (string $action, ?User $student, string $did, array $properties = []) => $student
            ? [$action, $student, str_replace(':student', $this->log->person($student), $did), $properties]
            : null;

        return match ($route->getName()) {
            'logout' => ['account.signed_out', $director, 'signed out'],
            'password.update', 'password.required.update' => ['account.password_changed', $director, 'changed their own password'],
            'profile.email.verify' => ['account.email_changed', $director, 'changed their own email address'],
            'update-additional-info' => ['account.information_updated', $director, 'updated their own information'],

            'enroll-student' => $about('enrollment.student_enrolled', User::find($route->parameter('studID')),
                'enrolled :student in ' . $this->courseSection($route->parameter('yearSectionId'))
                    . $this->count($subjects = $this->subjects((array) $request->input('classID', []))),
                ['year_section_id' => $route->parameter('yearSectionId'), 'subjects' => $subjects]),
            'move.student' => $about('enrollment.student_moved', $enrolled($route->parameter('enrolledStudentId')),
                'moved :student from ' . $this->courseSection(EnrolledStudent::find($route->parameter('enrolledStudentId'))?->year_section_id)
                    . ' to ' . $this->courseSection($route->parameter('yearSectionId')),
                ['year_section_id' => $route->parameter('yearSectionId')]),
            'enrollment.unenroll' => $about('enrollment.student_unenrolled', $enrolled($route->parameter('id')),
                'unenrolled :student from ' . $this->courseSection(EnrolledStudent::find($route->parameter('id'))?->year_section_id)
                    . $this->count($subjects = $this->subjects(
                        StudentSubject::where('enrolled_students_id', $route->parameter('id'))->pluck('year_section_subjects_id')->all())),
                ['enrolled_student_id' => $route->parameter('id'), 'subjects' => $subjects]),
            'enrollment.add.subject' => $about('enrollment.subject_added', $number($route->parameter('studentId')),
                'added ' . implode($subjects = $this->subjects([$route->parameter('classId')])) . ' to the subjects of :student',
                ['subjects' => $subjects]),
            'enrollment.delete.subject' => $about('enrollment.subject_removed',
                $this->log->studentOf($subject = StudentSubject::find($route->parameter('studentSubjectId'))),
                'removed ' . implode($subjects = $this->subjects([$subject?->year_section_subjects_id])) . ' from the subjects of :student',
                ['subjects' => $subjects]),
            'enrollment.save.staged-subjects' => $this->subjectChanges($request, $number($request->input('studentId')), $about),
            'enrollment.set-student-type' => $this->studentTypeChange($request, EnrolledStudent::find($route->parameter('id')), $about),
            'enrollment.corinfo.mark-printed' => $about('enrollment.cor_printed', $enrolled($request->input('enrolledStudentId')),
                'printed the COR of :student'),
            'download.section.students' => ['enrollment.students_downloaded', $director,
                'downloaded the students of ' . $this->courseSection(YearSection::where('school_year_id', $route->parameter('schoolYearId'))
                    ->whereRaw('MD5(course_id) = ?', [$route->parameter('courseId')])
                    ->where('year_level_id', $route->parameter('yearlevel'))
                    ->where('section', $route->parameter('section'))->value('id'))
                    . ' for ' . ($schoolYear = $this->log->schoolYear($route->parameter('schoolYearId')))['label'],
                ['school_year' => $schoolYear]],

            default => null,
        };
    }

    /** Subjects added and removed together, from the Edit button on a student's subjects. */
    private function subjectChanges(Request $request, ?User $student, Closure $about): ?array
    {
        $added = $this->subjects(collect($request->input('addedSubjects', []))->pluck('classId')->all());
        $removed = $this->subjects(StudentSubject::whereIn('id', collect($request->input('removedSubjects', []))->pluck('studentSubjectId'))
            ->whereHas('EnrolledStudent', fn ($query) => $query->where('student_id', $student?->id))
            ->pluck('year_section_subjects_id')->all());

        $did = array_filter([
            $added ? 'added ' . implode(', ', $added) : null,
            $removed ? 'removed ' . implode(', ', $removed) : null,
        ]);

        return $did
            ? $about('enrollment.subjects_changed', $student, 'changed the subjects of :student: ' . implode('; ', $did),
                ['added' => $added, 'removed' => $removed])
            : null;
    }

    private function studentTypeChange(Request $request, ?EnrolledStudent $enrolled, Closure $about): ?array
    {
        $type = fn ($id) => StudentType::find($id)?->student_type_name;
        $changes = $this->log->changes(
            ['student_type' => $type($enrolled?->student_type_id)],
            ['student_type' => $type($request->input('studentTypeId'))],
        );

        return $changes
            ? $about('enrollment.student_type_changed', $enrolled?->Student,
                'changed :student: ' . $this->log->describe($changes), ['changes' => $changes])
            : null;
    }

    /** The subjects of these classes, as "GE101 – Understanding the Self (BSIT-1A)". */
    private function subjects(array $classIds): array
    {
        return YearSectionSubjects::with('Subject')->whereIn('id', $classIds)->get()
            ->map(fn ($class) => "{$class->Subject?->subject_code} – {$class->Subject?->descriptive_title} ("
                . $this->courseSection($class->year_section_id) . ')')
            ->all();
    }

    private function count(array $subjects): string
    {
        return ' with ' . count($subjects) . (count($subjects) === 1 ? ' subject' : ' subjects');
    }

    private function logSearch(Request $request, Response $response, User $director): void
    {
        $name = $request->route()?->getName();
        $input = ['nstp-director.component.student-with-nstp' => 'studentId', 'enrollment.student-grades.search' => 'id_no', 'search-student' => 'key'][$name] ?? 'search';
        $list = self::SEARCHES[$name] ?? self::PAGES[$name] ?? null;

        // A lookup answers 400 when the student can't be enrolled; a search that failed otherwise says nothing.
        if ((!$list && $input === 'search') || (!$response->isSuccessful() && $response->getStatusCode() !== 400)) {
            return;
        }

        $term = trim((string) $request->input($input));
        $searched = $request->session()->get(self::SEARCHED, []);
        if ($term === ($searched[$name] ?? '')) {
            return;
        }
        $request->session()->put(self::SEARCHED, [$name => $term] + $searched);
        if ($term === '') {
            return;
        }

        $result = json_decode((string) $response->getContent(), true) ?? [];

        if ($input === 'studentId') {
            $student = User::find($result['studentInfo']['id'] ?? null);
            $this->log->record('nstp_students.looked_up', $student ?? $director,
                'looked up ' . ($student ? $this->log->person($student) : '"' . Str::limit($term, 100) . '"')
                    . ' to enroll in ' . strtoupper($request->route('component'))
                    . ($student ? '' : ', but: ' . rtrim(Str::squish($result['message'] ?? 'not found'), '.')),
                ['search' => $term]);

            return;
        }

        if ($input === 'id_no' && $result) {
            $student = User::where('user_role', 'student')->where('user_id_no', 'like', "%{$term}%")->first();
            $this->log->record('student_grades.viewed', $student ?? $director,
                "viewed the grades of {$this->log->person($student)}", ['search' => $term]);

            return;
        }

        $found = collect($result['data'] ?? $result)
            ->map(fn ($person) => trim("{$person['first_name']} {$person['last_name']}") . " ({$person['user_id_no']})")
            ->all();

        $this->log->search($list ?? 'the student grades', $term, $result['total'] ?? count($found), $found);
    }

    /** "BSIT-1A" */
    private function courseSection(int|string|null $id): string
    {
        $section = YearSection::with('Course')->find($id);

        return $section
            ? "{$section->Course?->course_name_abbreviation}-{$section->year_level_id}{$section->section}"
            : 'an unknown section';
    }

    private function page(Request $request): string
    {
        $route = $request->route();
        $name = $route?->getName();
        $faculty = fn () => $this->log->person(User::where('user_id_no', $route->parameter('facultyId'))->first());

        return self::PAGES[$name] ?? match ($name) {
            'nstp-director.component.sections' => 'the ' . strtoupper($route->parameter('component')) . ' sections',
            'nstp-director.component.sections.student-list' => 'the students of section '
                . strtoupper($route->parameter('component')) . "-{$route->parameter('section')}",
            'grades.faculty.subjects' => 'the grades submitted by ' . $faculty(),
            'faculty.subject.students' => 'the grades of section '
                . $this->log->section(NstpSection::whereRaw('SHA2(id, 256) = ?', [$route->parameter('sectionSubjectId')])->first())
                . ' submitted by ' . $faculty(),
            default => 'the page /' . ltrim($request->path(), '/'),
        };
    }

    /** A page the director went to: not data, a file, an error, or the same page reloading after a save. */
    private function openedPage(Request $request, Response $response): bool
    {
        if (!$request->isMethod('GET') || !$response->isSuccessful()) {
            return false;
        }

        if ($response->headers->has('X-Inertia')) {
            return trim((string) parse_url((string) $request->headers->get('referer'), PHP_URL_PATH), '/') !== trim($request->path(), '/');
        }

        return str_contains((string) $response->headers->get('Content-Type'), 'text/html');
    }

    private function succeeded(Request $request, Response $response): bool
    {
        // A refused form redirects back with errors for the next request.
        return $response->isSuccessful()
            || ($response->isRedirection() && !in_array('errors', $request->session()->get('_flash.new', []), true));
    }
}
