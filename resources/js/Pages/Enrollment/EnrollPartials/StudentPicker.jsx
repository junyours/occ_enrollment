import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import StudentSearch from '@/Components/StudentSearch';
import { cn, formatFullNameFML } from '@/Lib/Utils';
import { StudentCurriculumLine } from '../EnrollmentChecks';

const TYPES = [[1, 'Freshman'], [2, 'Transferee'], [3, 'Old'], [4, 'Returnee']];

/** Who is being enrolled: the search, their type with a suggestion, and the curriculum they follow. */
export function StudentPicker({ searchKey, student, loading, enrolled, type, suggested, errors, check, onSelect, onType }) {
    return (
        <section data-tour="enroll-student" aria-label="Student" className="scroll-mt-20 rounded-xl border bg-card p-4 shadow-sm sm:px-5">
            <div className="flex flex-wrap gap-x-5 gap-y-3">
                <div className="min-w-0 flex-[1_1_18rem] space-y-1.5">
                    <Label>Student</Label>
                    <StudentSearch key={searchKey} onSelect={onSelect} className={cn(errors.studentID && 'border-red-500')} />
                </div>
                <div className="flex-[0_1_12rem] space-y-1.5">
                    <Label htmlFor="student-type">Student type</Label>
                    <Select value={type} onValueChange={onType}>
                        <SelectTrigger id="student-type" className={cn(errors.studentType && 'border-red-500')}>
                            <SelectValue placeholder="Select..." />
                        </SelectTrigger>
                        <SelectContent>
                            {TYPES.map(([value, name]) => <SelectItem key={value} value={value}>{name}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </div>
            </div>

            <div className="mt-3 flex min-h-7 flex-wrap items-center gap-x-5 gap-y-1 text-sm" aria-live="polite">
                {loading && <Skeleton role="status" aria-label="Checking the student's records" className="h-4 w-72 max-w-full" />}
                {!loading && !student.id && <p className="text-muted-foreground">A new student needs an account before they can be enrolled.</p>}
                {!loading && student.id && (
                    <>
                        <p>
                            <span className="font-semibold">{formatFullNameFML(student)}</span>
                            <span className="text-muted-foreground"> · {student.user_id_no}</span>
                        </p>
                        {enrolled
                            ? <p className="font-medium text-orange-700 dark:text-orange-400">Already enrolled this semester</p>
                            : <StudentCurriculumLine check={check} studentIdNo={student.user_id_no} />}
                        {suggested && !enrolled && (
                            <p className="text-[13px] text-muted-foreground">
                                {suggested.name && <span className="font-medium text-foreground">Suggested: {suggested.name}. </span>}
                                {suggested.reason}
                            </p>
                        )}
                    </>
                )}
            </div>
        </section>
    );
}
