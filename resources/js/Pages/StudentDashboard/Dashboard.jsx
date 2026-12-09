import { useEffect, useRef } from 'react'
import { Link, router, usePoll } from '@inertiajs/react'
import {
    AlertTriangle,
    CalendarDays,
    ChevronRight,
    ClipboardCheck,
    Coffee,
    GraduationCap,
    Megaphone,
    UserX,
} from 'lucide-react'

import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout'
import { Button } from '@/Components/ui/button'
import { formatFullName, cn } from '@/Lib/Utils'
import Section from '@/Pages/InstructorDashboard/Partials/Section'
import StatusBadge from '@/Pages/InstructorClasses/ClassComponents/Classwork/Shared/StatusBadge'
import {
    PERIOD_LABEL,
    daysBetween,
    formatClock,
    formatDay,
    formatMoment,
    formatShortDay,
    plural,
    relativeDay,
    schoolHour,
} from '@/Pages/InstructorDashboard/dashboardUtils'
import StudentTodo from './Partials/StudentTodo'
import SeasonGreeting from '@/Components/Season/SeasonGreeting'
import { CardSeasonCorner } from '@/Components/Season/SeasonArt'

const ROW_LINK = 'group flex items-center gap-3 px-4 py-3 transition-colors hover:bg-muted/50 focus-visible:bg-muted/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring'

// Keeps the page current while it stays open: every few minutes, and right
// away on coming back to the tab after a while.
function useFreshDashboard() {
    usePoll(3 * 60 * 1000, { only: ['dashboard'] })
    const hiddenAt = useRef(null)

    useEffect(() => {
        const onChange = () => {
            if (document.visibilityState === 'hidden') {
                hiddenAt.current = Date.now()
                return
            }

            if (hiddenAt.current && Date.now() - hiddenAt.current > 60 * 1000) {
                router.reload({ only: ['dashboard'] })
            }

            hiddenAt.current = null
        }

        document.addEventListener('visibilitychange', onChange)

        return () => document.removeEventListener('visibilitychange', onChange)
    }, [])
}

function greeting(hour) {
    if (hour < 12) return 'Good morning'
    if (hour < 18) return 'Good afternoon'

    return 'Good evening'
}

function semesterLabel(schoolYear) {
    if (!schoolYear) return null

    return [schoolYear.semester && `${schoolYear.semester} Semester`, `${schoolYear.start_year}–${schoolYear.end_year}`]
        .filter(Boolean)
        .join(' ')
}

// A regular class opens its class page; NSTP classes have none for students.
function classHref(ref, tab) {
    if (!ref.hash) return null

    return `/classes/classroom/${ref.hash}${tab ? `?tab=${tab}` : ''}`
}

function timeRange(start, end) {
    if (!start) return 'Time TBA'

    return end ? `${formatClock(start)} – ${formatClock(end)}` : formatClock(start)
}

const STATE = {
    ongoing: { label: 'Now', tone: 'success' },
    upcoming: null,
    done: { label: 'Done', tone: 'neutral' },
    unknown: null,
}

function MeetingRow({ meeting, isNext }) {
    const href = classHref(meeting.class)
    const state = isNext ? { label: 'Next', tone: 'info' } : STATE[meeting.state]
    const done = meeting.state === 'done'
    const content = (
        <>
            <div className="w-16 shrink-0 self-start text-xs tabular-nums text-muted-foreground sm:w-[5.5rem]">
                <p className={cn('font-medium', done ? 'text-muted-foreground' : 'text-foreground')}>
                    {meeting.start ? formatClock(meeting.start) : 'TBA'}
                </p>
                {meeting.end && <p>{formatClock(meeting.end)}</p>}
            </div>
            {/* Titles and rooms wrap instead of being cut off on phones. */}
            <div className="min-w-0 flex-1">
                <p className={cn('text-sm font-medium sm:truncate', done && 'text-muted-foreground')}>{meeting.class.title}</p>
                <p className="text-xs text-muted-foreground sm:truncate">
                    {[meeting.class.code, meeting.room ? `Room ${meeting.room}` : 'Room TBA', meeting.instructor && formatFullName(meeting.instructor)]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
            </div>
            {state && <StatusBadge tone={state.tone} className="shrink-0">{state.label}</StatusBadge>}
            {href && <ChevronRight aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />}
        </>
    )

    return (
        <li>
            {href
                ? <Link href={href} className={ROW_LINK}>{content}</Link>
                : <div className="flex items-center gap-3 px-4 py-3">{content}</div>}
        </li>
    )
}

function TodayClasses({ meetings, next, today, className, corner }) {
    const nextIndex = meetings.findIndex((meeting) => meeting.state === 'upcoming')
    const ongoing = meetings.some((meeting) => meeting.state === 'ongoing')
    const left = meetings.filter((meeting) => meeting.state === 'upcoming' || meeting.state === 'ongoing').length

    return (
        <Section
            id="today"
            title="Today's classes"
            meta={meetings.length > 0 && (left > 0 ? `${plural(left, 'class', 'classes')} left` : 'Done for today')}
            className={className}
            corner={corner}
        >
            {meetings.length > 0 && (
                <ul className="divide-y">
                    {meetings.map((meeting, index) => (
                        <MeetingRow
                            key={`${meeting.class.key}-${meeting.start}-${index}`}
                            meeting={meeting}
                            // "Next" only when no class is going on right now.
                            isNext={!ongoing && index === nextIndex}
                        />
                    ))}
                </ul>
            )}

            {meetings.length === 0 && (
                <p className="flex items-center gap-2 px-4 pt-4 text-sm text-muted-foreground">
                    <Coffee aria-hidden="true" className="size-4" />
                    No classes today.
                </p>
            )}

            {next && (
                <div className={cn('px-4 pb-4', meetings.length > 0 ? 'border-t pt-3' : 'pt-2')}>
                    <p className="text-xs font-medium text-muted-foreground">
                        Next class day: {relativeDay(next.date, today)}
                        {daysBetween(today, next.date) > 1 && `, ${formatShortDay(next.date)}`}
                    </p>
                    <ul className="mt-2 space-y-1.5">
                        {next.classes.map((meeting, index) => (
                            <li key={`${meeting.class.key}-${index}`} className="flex gap-3 text-sm">
                                <span className="w-[5.5rem] shrink-0 text-xs tabular-nums leading-5 text-muted-foreground">
                                    {meeting.start ? formatClock(meeting.start) : 'TBA'}
                                </span>
                                <span className="min-w-0 truncate">{meeting.class.title}</span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {meetings.length === 0 && !next && <div className="pb-4" />}
        </Section>
    )
}

// Absences in a row and the open faculty evaluation: things to act on soon.
function HeadsUp({ absences, evaluation, dropAfter, today, className }) {
    const evaluationLeft = evaluation ? evaluation.total - evaluation.done : 0

    if (absences.length === 0 && evaluationLeft <= 0) return null

    const daysLeft = evaluation ? daysBetween(today, evaluation.end_date) : null

    return (
        <Section id="heads-up" title="Heads up" className={className}>
            <ul className="divide-y">
                {absences.map((row) => {
                    const href = classHref(row.class, 'attendance')
                    const tone = row.reached_limit
                        ? 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300'
                        : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'
                    const body = (
                        <>
                            <span className={cn('flex size-8 shrink-0 items-center justify-center rounded-full', tone)}>
                                <UserX aria-hidden="true" className="size-4" />
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="text-sm font-medium">
                                    {plural(row.absences, 'absence')} in a row · {row.class.code}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {row.reached_limit
                                        ? `${row.class.title}. ${dropAfter} in a row can get you dropped. Talk to your instructor.`
                                        : `${row.class.title}. One more and you could be dropped.`}
                                </p>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    Missed {row.dates.map((date) => formatShortDay(date)).join(', ')}
                                </p>
                            </div>
                            {href && <ChevronRight aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />}
                        </>
                    )

                    return (
                        <li key={row.class.key}>
                            {href ? <Link href={href} className={cn(ROW_LINK, 'items-start')}>{body}</Link> : <div className="flex items-start gap-3 px-4 py-3">{body}</div>}
                        </li>
                    )
                })}

                {evaluationLeft > 0 && (
                    <li>
                        <Link href={route('student.evaluation')} className={cn(ROW_LINK, 'items-start')}>
                            <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                <ClipboardCheck aria-hidden="true" className="size-4" />
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="text-sm font-medium">Faculty evaluation is open</p>
                                <p className={cn('text-xs', daysLeft !== null && daysLeft <= 2 ? 'text-amber-800 dark:text-amber-300' : 'text-muted-foreground')}>
                                    {plural(evaluationLeft, 'instructor')} left to evaluate
                                    {/* Past its end date but still open: no closing date to give. */}
                                    {daysLeft >= 0 && ` · closes ${daysLeft <= 1 ? relativeDay(evaluation.end_date, today).toLowerCase() : formatDay(evaluation.end_date)}`}
                                </p>
                                <p className="mt-0.5 text-xs text-muted-foreground">You'll see your grades after you evaluate.</p>
                            </div>
                            <ChevronRight aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />
                        </Link>
                    </li>
                )}
            </ul>
        </Section>
    )
}

function GradesReleased({ grades, className }) {
    if (grades.length === 0) return null

    return (
        <Section id="grades" title="Grades released" className={className}>
            <ul className="divide-y">
                {grades.map((grade) => (
                    <li key={`${grade.class.key}-${grade.period}`}>
                        <Link
                            href={grade.visible ? route('enrollment-record') : route('student.evaluation')}
                            className={cn(ROW_LINK, 'items-start')}
                        >
                            <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                                <GraduationCap aria-hidden="true" className="size-4" />
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="text-sm font-medium">{PERIOD_LABEL[grade.period]} grade · {grade.class.title}</p>
                                <p className="text-xs text-muted-foreground">
                                    {grade.visible
                                        ? 'View it in your enrollment record.'
                                        : 'Evaluate your instructor to see it.'}
                                    {grade.released_at && <> · Released {formatMoment(grade.released_at)}</>}
                                </p>
                            </div>
                            <ChevronRight aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />
                        </Link>
                    </li>
                ))}
            </ul>
        </Section>
    )
}

function Announcements({ announcements, className }) {
    const { total, items } = announcements
    const more = total - items.length

    return (
        <Section id="announcements" title="New announcements" meta={total > 0 && `${total} unread`} className={className}>
            {items.length === 0 ? (
                <p className="flex items-center gap-2 px-4 py-6 text-sm text-muted-foreground">
                    <Megaphone aria-hidden="true" className="size-4" />
                    No new announcements.
                </p>
            ) : (
                <ul className="divide-y">
                    {items.map((post) => (
                        <li key={post.id}>
                            <Link href={classHref(post.class, 'announcements')} className={cn(ROW_LINK, 'items-start')}>
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-xs text-muted-foreground">
                                        <span className="font-medium text-foreground">{post.class.code}</span>
                                        {' · '}{post.author}
                                        {post.posted_at && <> · {formatMoment(post.posted_at)}</>}
                                    </p>
                                    <p className="mt-0.5 line-clamp-2 text-sm">{post.excerpt || 'Open to read it.'}</p>
                                </div>
                                <ChevronRight aria-hidden="true" className="mt-1 size-4 shrink-0 text-muted-foreground" />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
            {more > 0 && (
                <p className="border-t px-4 py-2 text-xs text-muted-foreground">
                    {plural(more, 'more announcement')} in your classes.
                </p>
            )}
        </Section>
    )
}

function NotEnrolled({ schoolYear }) {
    return (
        <div className="flex flex-col items-center rounded-xl border border-dashed px-6 py-16 text-center">
            <CalendarDays aria-hidden="true" className="size-10 text-muted-foreground/50" />
            <p className="mt-3 text-sm font-medium">
                {schoolYear ? 'No classes this semester' : 'No current semester'}
            </p>
            <p className="mt-1 max-w-sm text-sm text-muted-foreground">
                {schoolYear
                    ? "Once you're enrolled, your classes, classwork and announcements show up here."
                    : 'Your classes will show up here once the registrar sets the current semester.'}
            </p>
            <div className="mt-4 flex flex-wrap justify-center gap-2">
                <Button asChild variant="outline" size="sm">
                    <Link href={route('classes')}>All classes</Link>
                </Button>
                <Button asChild variant="outline" size="sm">
                    <Link href={route('enrollment-record')}>Enrollment record</Link>
                </Button>
            </div>
        </div>
    )
}

export default function Dashboard({ dashboard }) {
    useFreshDashboard()

    const {
        first_name: firstName,
        school_year: schoolYear,
        now,
        drop_after: dropAfter,
        enrolled,
        today: meetings,
        next,
        absences,
        announcements,
        grades,
        evaluation,
    } = dashboard

    // `now` is school time, so its date is the school's today.
    const today = now.slice(0, 10)
    const semester = semesterLabel(schoolYear)
    const name = firstName ? firstName.trim().split(/\s+/)[0] : ''
    const displayName = name && `${name.charAt(0).toUpperCase()}${name.slice(1).toLowerCase()}`
    const hasAlerts = absences.length > 0 || (evaluation && evaluation.done < evaluation.total)

    return (
        <div className="space-y-6 pb-8">
            <div>
                <SeasonGreeting
                    className="text-2xl font-semibold tracking-tight"
                    firstName={displayName}
                    fallback={`${greeting(schoolHour(now))}${displayName ? `, ${displayName}` : ''}`}
                />
                <p className="text-sm text-muted-foreground">
                    {formatDay(today, { weekday: 'long', month: 'long', year: 'numeric' })}
                    {semester && <> · <span className="whitespace-nowrap">{semester}</span></>}
                </p>
            </div>

            {!enrolled ? (
                <NotEnrolled schoolYear={schoolYear} />
            ) : (
                <>
                    {/* Warnings first, on every screen: they matter most. */}
                    {hasAlerts && <HeadsUp absences={absences} evaluation={evaluation} dropAfter={dropAfter} today={today} />}

                    <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,26rem)] xl:items-start">
                        <div className="space-y-6">
                            <TodayClasses meetings={meetings} next={next} today={today} corner={<CardSeasonCorner />} />
                            <StudentTodo schoolYearId={schoolYear?.id} />
                        </div>
                        <div className="space-y-6">
                            <GradesReleased grades={grades} />
                            <Announcements announcements={announcements} />
                        </div>
                    </div>
                </>
            )}
        </div>
    )
}

Dashboard.layout = (page) => <AuthenticatedLayout title="Dashboard" seasonal children={page} />
