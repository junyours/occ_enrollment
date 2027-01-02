export const isEnabled = (value) => value === true || value === 1 || value === '1';

const isValidDate = (value) => {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    const date = new Date(`${value}T00:00:00Z`);
    return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
};

/** "2026-12-01" as "Dec 1, 2026" */
export const formatDate = (date) => new Intl.DateTimeFormat('en-US', { timeZone: 'UTC', month: 'short', day: 'numeric', year: 'numeric' }).format(new Date(`${date.slice(0, 10)}T12:00:00Z`));

const localDate = () => {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
};

export function getEnrollmentStatus(schoolYear, today) {
    if (!today && schoolYear.enrollment_status) {
        const status = schoolYear.enrollment_status.toLowerCase();
        if (['open', 'paused', 'scheduled', 'closed'].includes(status)) return status[0].toUpperCase() + status.slice(1);
    }
    const date = today || schoolYear.status_date || localDate();
    const start = schoolYear.start_date?.slice(0, 10);
    const end = schoolYear.end_date?.slice(0, 10);
    if (!isValidDate(start) || !isValidDate(end) || start > end) return 'Closed';
    if (date > end) return 'Closed';
    if (!isEnabled(schoolYear.allow_enrollment)) return 'Paused';
    return date < start ? 'Scheduled' : 'Open';
}

/** What new enrollment dates do as soon as they are saved, or '' when enrollment stays as it is. */
export function datesNote(schoolYear, dates) {
    const before = getEnrollmentStatus(schoolYear);
    const after = getEnrollmentStatus({ ...schoolYear, ...dates, enrollment_status: undefined });
    if (after === before) return '';

    return {
        Open: 'Enrollment opens as soon as you save.',
        Scheduled: before === 'Open' ? `Enrollment stops as soon as you save, until ${formatDate(dates.start_date)}.` : `Enrollment opens on ${formatDate(dates.start_date)}.`,
        Paused: 'Enrollment stays paused until you continue it.',
        Closed: 'Enrollment closes as soon as you save, and the semester can then only be viewed.',
    }[after];
}

/** The colors of a state, also for other things than enrollment. */
export const getEnrollmentStatusClass = (status) => ({
    Open: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    Scheduled: 'border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-800 dark:bg-blue-950 dark:text-blue-300',
    Paused: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-300',
    Closed: 'border-border bg-muted text-muted-foreground',
}[status] || 'border-border bg-muted text-muted-foreground');

// Grade upload for one period, from the dates set on the registrar's Grade
// Submission page: { status: not_set | scheduled | open | closed, opens_at, closes_at }.
const formatUploadTime = (iso) => new Intl.DateTimeFormat('en-PH', {
    timeZone: 'Asia/Manila', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit',
}).format(new Date(iso));

const PERIODS = [['midterm', 'Midterm'], ['final', 'Final']];

/** Midterm and final upload in one line: what it says, and its badge (tone is for getEnrollmentStatusClass). */
export function gradeUploadSummary(uploads) {
    const all = PERIODS.map(([period, label]) => ({ label, ...uploads[period] }));
    const open = all.filter(({ status }) => status === 'open');
    const day = (iso) => new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', month: 'short', day: 'numeric' }).format(new Date(iso));
    const text = ({ label, status, opens_at: opens, closes_at: closes }) => ({
        open: closes ? `${label} is open until ${day(closes)}.` : `${label} is open.`,
        scheduled: `${label} opens ${opens && day(opens)}.`,
        closed: `${label} closed ${closes && day(closes)}.`,
    }[status] ?? `${label} has no dates yet.`);
    const [tone, label] = open.length > 0 ? ['Open', open.length === 1 ? `${open[0].label} open` : 'Open']
        : all.some(({ status }) => status === 'scheduled') ? ['Scheduled', 'Scheduled']
            : all.some(({ status }) => status === 'closed') ? ['Closed', 'Closed']
                : ['Closed', 'Not set'];

    return { text: all.every(({ status }) => status === 'not_set') ? 'No dates yet' : all.map(text).join(' '), tone, label };
}

/** The student evaluation, which the guidance office opens and closes itself, whatever its dates are. */
export function evaluationSummary({ evaluation, semester_id: semester, status_date: today }) {
    if (!evaluation) {
        return Number(semester) === 3
            ? { text: 'Summer has no student evaluation.', tone: 'Closed', label: 'None' }
            : { text: 'The guidance office has not set it yet.', tone: 'Closed', label: 'Not set' };
    }

    const { status, start_date: starts, end_date: ends } = evaluation;
    const dates = `${formatDate(starts)} – ${formatDate(ends)}`;

    if (status === 'active') {
        return ends < today
            ? { text: `${dates}. The guidance office has not closed it yet.`, tone: 'Paused', label: 'Still open' }
            : { text: `${dates}. Set by the guidance office.`, tone: 'Open', label: 'Open' };
    }

    return status === 'pending'
        ? { text: `${dates}. Set by the guidance office.`, tone: 'Scheduled', label: 'Not open yet' }
        : { text: `${dates}. Set by the guidance office.`, tone: 'Closed', label: 'Closed' };
}

/**
 * What to look at before a semester becomes the current one (App\Services\SemesterReadiness).
 * `missing` is what the question says about one that is not ready.
 */
export function readinessChecks({ like, likeName, sections, sections_before: before, classes, timed, with_teacher: taught }, uploads) {
    const number = (value) => value.toLocaleString('en-US');
    const count = (value, one, many) => `${number(value)} ${value === 1 ? one : many}`;
    const ofClasses = (title, done, without) => {
        const left = classes - done;

        return {
            title,
            text: classes === 0 ? 'There are no classes yet' : `${number(done)} of ${number(classes)}`,
            ok: classes > 0 && left === 0,
            label: classes === 0 ? 'None yet' : left === 0 ? 'Ready' : `${number(left)} left`,
            // Without classes, the sections say it already.
            missing: classes > 0 && `${count(left, 'class', 'classes')} without ${without}`,
        };
    };
    const fewer = like ? Math.max(before - sections, 0) : 0;
    const unset = PERIODS.filter(([period]) => uploads[period].status === 'not_set').map(([, label]) => label);

    return [
        {
            title: 'Sections',
            text: like ? `${number(sections)} made, ${likeName} has ${number(before)}` : `${number(sections)} made`,
            ok: sections > 0 && fewer === 0,
            label: sections === 0 ? 'None yet' : fewer > 0 ? `${number(fewer)} fewer` : 'Ready',
            missing: sections === 0 ? 'no sections' : `${count(fewer, 'section', 'sections')} fewer than ${likeName}`,
        },
        ofClasses('Classes with a day and time', timed, 'a day and time'),
        ofClasses('Classes with an instructor', taught, 'an instructor'),
        {
            title: 'Grade upload dates',
            text: unset.length === 0 ? 'Midterm and final have dates' : unset.length === 1 ? `${unset[0]} has no dates yet` : 'Instructors can’t upload grades until they have dates',
            ok: unset.length === 0,
            label: unset.length === 0 ? 'Ready' : 'Not set',
            missing: unset.length === 1 ? `no dates for ${unset[0].toLowerCase()} grade upload` : 'no dates for grade upload',
        },
    ];
}

/** More than 0 when a semester comes after another one. */
export const compareSemesters = (semester, other) => Number(semester.start_year) - Number(other.start_year) || Number(semester.semester_id) - Number(other.semester_id);

export function gradeUploadLabel(upload) {
    return { open: 'Open', scheduled: 'Scheduled', closed: 'Closed' }[upload?.status] || 'Not open';
}

export function gradeUploadDetail(upload) {
    if (!upload || upload.status === 'not_set') return 'No opening time set';
    if (upload.status === 'scheduled') return `Opens ${formatUploadTime(upload.opens_at)}`;
    if (upload.status === 'closed') return `Closed ${formatUploadTime(upload.closes_at)}`;
    return upload.closes_at ? `Until ${formatUploadTime(upload.closes_at)}` : 'No closing time';
}

export function getNextSchoolYear(schoolYears) {
    const latest = [...schoolYears].sort((a, b) => Number(b.start_year) - Number(a.start_year) || Number(b.end_year) - Number(a.end_year) || Number(b.semester_id) - Number(a.semester_id))[0];
    const nextAcademicYear = latest && Number(latest.semester_id) === 3;
    const startYear = latest ? Number(nextAcademicYear ? latest.end_year : latest.start_year) : new Date().getFullYear();
    return {
        start_year: String(startYear),
        end_year: String(latest && !nextAcademicYear ? latest.end_year : startYear + 1),
        semester_id: latest && !nextAcademicYear ? Number(latest.semester_id) + 1 : 1,
        start_date: '', end_date: '',
    };
}

export function validateSchoolYear(form, schoolYears) {
    const errors = {};
    if (!/^[1-9]\d{3}$/.test(String(form.start_year))) errors.start_year = 'Enter a valid four-digit starting year.';
    if (!/^[1-9]\d{3}$/.test(String(form.end_year))) errors.end_year = 'Enter a valid four-digit ending year.';
    else if (Number(form.end_year) <= Number(form.start_year)) errors.end_year = 'Ending year must be after starting year.';
    if (![1, 2, 3].includes(Number(form.semester_id))) errors.semester_id = 'Choose a semester.';
    if (!form.start_date) errors.start_date = 'Choose when enrollment starts.';
    else if (!isValidDate(form.start_date)) errors.start_date = 'Enter a valid enrollment starting date.';
    if (!form.end_date) errors.end_date = 'Choose when enrollment ends.';
    else if (!isValidDate(form.end_date)) errors.end_date = 'Enter a valid enrollment ending date.';
    else if (form.start_date && form.end_date < form.start_date) errors.end_date = 'Enrollment must end on or after the starting date.';
    if (schoolYears.some((year) => String(year.id) !== String(form.id) && Number(year.start_year) === Number(form.start_year) && Number(year.end_year) === Number(form.end_year) && Number(year.semester_id) === Number(form.semester_id))) errors.semester_id = 'This semester already exists for the selected academic year.';
    return errors;
}

