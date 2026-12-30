import React from 'react'
import { Bell, CalendarClock, Eye, Hand, Send, Undo2, Users } from 'lucide-react'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/Components/ui/alert-dialog'
import { Button, buttonVariants } from '@/Components/ui/button'
import { formatStamp } from '../InstructorClasses/ClassComponents/GradePartials/UploadWindow'

/*
 * Verified midterm grades deploy themselves to the students, after the number
 * of working days the registrar set (App\Services\GradeDeployment). The
 * program head and the NSTP director are warned before they verify. (Final
 * grades wait for the registrar.)
 */

const hasGrade = (value) => value !== null && value !== undefined && value !== ''
export const count = (number, word, words = `${word}s`) => `${number.toLocaleString('en')} ${number === 1 ? word : words}`

export function Fact({ icon: Icon, children }) {
    return (
        <li className="flex items-start gap-3">
            <Icon aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-amber-700 dark:text-amber-400" />
            <span>{children}</span>
        </li>
    )
}

/** Beside "Midterm grade" or "Final grade" while verified grades wait for their date, or are on hold. */
export function DeployDate({ status, at, held }) {
    if (status !== 'verified' || (!at && !held)) return null

    if (held) {
        return (
            <p className="flex items-center gap-1.5 whitespace-nowrap text-xs font-medium text-amber-700 dark:text-amber-400">
                <Hand aria-hidden="true" className="size-3.5" />
                On hold
            </p>
        )
    }

    return (
        <p className="flex items-center gap-1.5 whitespace-nowrap text-xs font-medium text-amber-700 dark:text-amber-400">
            <CalendarClock aria-hidden="true" className="size-3.5" />
            Deploys {formatStamp(at)}
        </p>
    )
}

/**
 * `plan` is how many working days they wait and the date that is. `students`
 * are as the page lists them, `needsEvaluation` when they can't see a grade
 * before evaluating, and `nstp` for grades the registrar has no page for.
 */
export function VerifyMidtermButton({ title, plan, students, needsEvaluation = false, nstp = false, onConfirm, disabled }) {
    const waits = plan.days > 0
    const missing = students.filter((student) => !hasGrade(student.midterm_grade)).length
    const dropped = students.filter((student) => hasGrade(student.midterm_grade) && Number(student.midterm_grade) === 0).length

    return (
        <AlertDialog>
            <AlertDialogTrigger asChild>
                <Button disabled={disabled}>Verify</Button>
            </AlertDialogTrigger>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{waits ? 'Verify these midterm grades?' : 'Verify and deploy these midterm grades?'}</AlertDialogTitle>
                    <AlertDialogDescription>{title}</AlertDialogDescription>
                </AlertDialogHeader>
                <ul className="space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm dark:border-amber-900 dark:bg-amber-950/30">
                    {waits ? (
                        <Fact icon={CalendarClock}>
                            <strong className="font-semibold">They’ll be deployed automatically on {formatStamp(plan.at)}.</strong>{' '}
                            That’s {count(plan.days, 'working day')} from now.
                        </Fact>
                    ) : (
                        <Fact icon={Send}><strong className="font-semibold">Verifying deploys them right away.</strong> The registrar won’t check them first.</Fact>
                    )}
                    <Fact icon={Bell}>
                        The students are notified {waits ? 'that day' : 'at once'}. {needsEvaluation
                            ? 'They can see their grade once they’ve evaluated their instructor.'
                            : 'They can see their grade then.'}
                    </Fact>
                    <Fact icon={Undo2}>
                        {waits && 'You can unverify them until then. '}
                        {nstp
                            ? `${waits ? 'After that' : 'If something is wrong'}, you can take them back, but some students may have seen them already.`
                            : `${waits ? 'After that' : 'Once they’re out'}, only the registrar can take them back.`}
                    </Fact>
                    <Fact icon={Users}>
                        {count(students.length, 'student')}
                        {dropped > 0 && `, ${dropped} marked dropped (0.0)`}
                        {missing > 0 && <strong className="font-semibold text-red-700 dark:text-red-400">, {missing} without a midterm grade</strong>}
                    </Fact>
                </ul>
                <AlertDialogFooter>
                    <AlertDialogCancel>Go back</AlertDialogCancel>
                    <AlertDialogAction onClick={onConfirm}>{waits ? 'Verify' : 'Verify and deploy'}</AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    )
}

/** For NSTP, which the registrar doesn't deploy or undeploy. */
export function TakeBackButton({ period, title, onConfirm, disabled }) {
    return (
        <AlertDialog>
            <AlertDialogTrigger asChild>
                <Button variant="outline" disabled={disabled}>Take back</Button>
            </AlertDialogTrigger>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Take back these {period} grades?</AlertDialogTitle>
                    <AlertDialogDescription>{title}</AlertDialogDescription>
                </AlertDialogHeader>
                <ul className="space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm dark:border-amber-900 dark:bg-amber-950/30">
                    <Fact icon={Eye}>The students can’t see them any more. Some may have seen them already.</Fact>
                    <Fact icon={Undo2}>They go back to submitted, so you can reject them for changes or verify them again.</Fact>
                </ul>
                <AlertDialogFooter>
                    <AlertDialogCancel>Go back</AlertDialogCancel>
                    <AlertDialogAction className={buttonVariants({ variant: 'destructive' })} onClick={onConfirm}>Take back</AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    )
}
