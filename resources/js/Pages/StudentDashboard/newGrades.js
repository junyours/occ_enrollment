/**
 * The dashboard's one row about newly released grades: what it says and what
 * it opens. Null when nothing is new.
 *
 * grades: one per class and period (App\Services\StudentDashboard). `visible`
 * is false while the student hasn't evaluated the class's instructor.
 */
export function newGradesRow(grades, evaluationOpen) {
    if (grades.length === 0) return null

    const hidden = grades.filter((grade) => !grade.visible)
    const allHidden = hidden.length === grades.length

    return {
        title: `${released(grades)} released`,
        detail: detail(grades.length, hidden, allHidden, evaluationOpen),
        opens: allHidden && evaluationOpen ? 'evaluation' : 'record',
    }
}

/** "1 final grade", "3 midterm grades", "3 midterm and 2 final grades" */
function released(grades) {
    const counts = ['midterm', 'final']
        .map((period) => [grades.filter((grade) => grade.period === period).length, period])
        .filter(([count]) => count > 0)
        .map(([count, period]) => `${count} ${period}`)

    return `${counts.join(' and ')} ${grades.length === 1 ? 'grade' : 'grades'}`
}

function detail(total, hidden, allHidden, evaluationOpen) {
    const them = total === 1 ? 'it' : 'them'

    if (hidden.length === 0) return `See ${them} in your enrollment record.`

    if (!evaluationOpen) {
        return allHidden
            ? `You'll see ${them} after the faculty evaluation, which isn't open now.`
            : "Some show only after the faculty evaluation, which isn't open now."
    }

    // A class's midterm and final wait on the same instructor.
    const instructors = new Set(hidden.map((grade) => grade.class.key)).size

    if (!allHidden) return `Evaluate ${instructors} more ${instructors === 1 ? 'instructor' : 'instructors'} to see all of them.`

    return `Evaluate your ${instructors === 1 ? 'instructor' : 'instructors'} to see ${them}.`
}
