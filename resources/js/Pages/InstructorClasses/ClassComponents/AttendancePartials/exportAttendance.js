import ExcelJS from 'exceljs'
import { studentName } from './attendanceUtils'

const HEADER = 8
const FIRST = HEADER + 1

const colors = {
    navy: 'FF172D4D',
    blue: 'FF245CB3',
    ink: 'FF243247',
    muted: 'FF64748B',
    stripe: 'FFF3F6FA',
    line: 'FFD9E2EF',
    white: 'FFFFFFFF',
}

const statuses = [
    ['Present', 'FFDCFCE7', 'FF166534'],
    ['Late', 'FFFEF3C7', 'FF92400E'],
    ['Absent', 'FFFFE4E6', 'FF9F1239'],
    ['Excused', 'FFE0F2FE', 'FF075985'],
    ['Unmarked', 'FFF1F5F9', 'FF64748B'],
]

const fill = (argb) => ({
    type: 'pattern',
    pattern: 'solid',
    fgColor: { argb },
})

const label = (status) =>
    statuses.find(
        ([name]) => name.toLowerCase() === status
    )?.[0] || 'Unmarked'

const dateValue = (date) =>
    new Date(`${date}T00:00:00Z`)

const formula = (expression, result) => ({
    formula: expression,
    result,
})

function meetingState(session) {
    if (session.status === 'cancelled') return 'Cancelled'
    if (session.locked_at) return 'Locked'
    if (!session.roster_initialized_at) return 'Not started'
    return 'Open'
}

function setupSheet(
    workbook,
    name,
    title,
    headers,
    widths,
    data
) {
    const sheet = workbook.addWorksheet(name, {
        views: [{
            state: 'frozen',
            xSplit: name === 'Student totals' ? 2 : 0,
            ySplit: HEADER,
            showGridLines: false,
        }],
        pageSetup: {
            orientation: 'landscape',
            paperSize: 9,
            fitToPage: true,
            fitToWidth: 1,
            fitToHeight: 0,
            printTitlesRow: `1:${HEADER}`,
        },
        properties: {
            tabColor: { argb: colors.blue },
        },
    })

    sheet.columns = widths.map((width) => ({ width }))

    sheet.getCell('A2').value = title
    sheet.getCell('A2').font = {
        name: 'Arial',
        size: 16,
        bold: true,
        color: { argb: colors.navy },
    }
    sheet.getRow(2).height = 28

    const classLabel =
        data.class_label || `Class ${data.class_id}`

    sheet.getCell('A3').value =
        `${classLabel} — ${data.date || 'All dates (Midterm and Final)'
        }`

    const timeZone = data.time_zone || 'Asia/Manila'
    const generated = new Intl.DateTimeFormat('en-PH', {
        timeZone,
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(data.generated_at))

    const periodLabel = {
        all: 'All periods',
        midterm: 'Midterm',
        final: 'Final',
    }[data.period || 'all']

    sheet.getCell('A3').value =
        `${data.class_label || `Class ${data.class_id}`} — ` +
        `${data.date || 'All dates'} · ${periodLabel}`

    sheet.getCell('A5').value =
        'Counts exclude cancelled meetings. Attendance = ' +
        '(Present + Late) ÷ (Present + Late + Absent).'

    const cancelled = data.sessions.filter(
        (session) => session.status === 'cancelled'
    ).length

    const unstarted = data.sessions.filter(
        (session) => !session.roster_initialized_at
    ).length

    sheet.getCell('A6').value =
        `${data.sessions.length} meetings. ` +
        `${cancelled} cancelled. ` +
        `${unstarted} without a captured roster. ` +
        'Blank rates have no counted meetings.'

    for (let row = 3; row <= 6; row += 1) {
        sheet.getCell(`A${row}`).font = {
            name: 'Arial',
            size: 10,
            color: { argb: colors.muted },
        }
        sheet.getRow(row).height = 20
    }

    sheet.getRow(HEADER).values = headers
    sheet.getRow(HEADER).height = 32

    sheet.getRow(HEADER).eachCell((cell) => {
        cell.font = {
            name: 'Arial',
            size: 10,
            bold: true,
            color: { argb: colors.white },
        }

        cell.fill = fill(colors.navy)

        cell.alignment = {
            horizontal: 'center',
            vertical: 'middle',
            wrapText: true,
        }

        cell.border = {
            right: {
                style: 'thin',
                color: { argb: colors.white },
            },
        }
    })

    return sheet
}

function bodyRow(sheet, values) {
    const row = sheet.addRow(
        values.map((value) => value === '' ? null : value)
    )

    row.height = 26

    row.eachCell({ includeEmpty: true }, (cell) => {
        cell.font = {
            name: 'Arial',
            size: 10,
            color: { argb: colors.ink },
        }

        cell.alignment = {
            vertical: 'middle',
            horizontal:
                typeof cell.value === 'number' ? 'right' : 'left',
        }

        if ((row.number - FIRST) % 2) {
            cell.fill = fill(colors.stripe)
        }
    })

    return row
}

export async function createAttendanceWorkbook(data) {

    if (
        !Array.isArray(data.sessions) ||
        !Array.isArray(data.records)
    ) {
        throw new Error('Invalid attendance export response.')
    }

    if (!data.sessions.length) {
        throw new Error('There are no meetings in this range.')
    }

    const sessions = [...data.sessions].sort(
        (a, b) =>
            a.attendance_date.localeCompare(b.attendance_date) ||
            a.session_number - b.session_number
    )

    const sessionMap = new Map(
        sessions.map((session) => [String(session.id), session])
    )

    const students = new Map()

    for (const record of data.records) {
        const id = String(record.student_subject_id)
        const sessionId = String(record.attendance_session_id)

        if (!sessionMap.has(sessionId)) {
            throw new Error('Invalid meeting in export.')
        }

        if (!students.has(id)) {
            students.set(id, {
                ...record,
                marks: new Map(),
                counts: statuses.map(() => 0),
            })
        }

        const student = students.get(id)

        if (student.marks.has(sessionId)) {
            throw new Error('Duplicate attendance record in export.')
        }

        student.marks.set(sessionId, record)

        if (sessionMap.get(sessionId).status !== 'cancelled') {
            const index = statuses.findIndex(
                ([name]) => name === label(record.status)
            )

            student.counts[index] += 1
        }
    }

    const sorted = [...students.values()].sort(
        (a, b) =>
            studentName(a).localeCompare(studentName(b)) ||
            String(a.student_subject_id).localeCompare(
                String(b.student_subject_id)
            )
    )

    if (
        sessions.length + 8 > 16384 ||
        sorted.length + HEADER + 1 > 1048576
    ) {
        throw new Error(
            'This export exceeds Excel limits. Choose a smaller date range.'
        )
    }

    const workbook = new ExcelJS.Workbook()

    workbook.creator = 'Attendance'
    workbook.created = new Date(data.generated_at)
    workbook.calcProperties.fullCalcOnLoad = true

    const summary = setupSheet(
        workbook,
        'Student totals',
        'Attendance summary',
        [
            'Student ID',
            'Student name',
            ...statuses.map(([name]) => name),
            'Counted',
            'Attendance %',
            'Enrollment ID',
        ],
        [20, 40, 11, 11, 11, 11, 12, 12, 17, 20],
        data
    )

    const records = setupSheet(
        workbook,
        'Attendance records',
        'Attendance by meeting',
        [
            'Student ID',
            'Student name',
            ...sessions.map((session) =>
                dateValue(session.attendance_date)
            ),
            'Enrollment ID',
            ...statuses.map(([name]) => name),
        ],
        [
            20,
            40,
            ...sessions.map(() => 20),
            20,
            ...statuses.map(() => 12),
        ],
        data
    )

    // Freeze student ID + name, and all rows above the students.
    records.views = [{
        state: 'frozen',
        xSplit: 2,
        ySplit: HEADER,
        topLeftCell: 'C9',
        activeCell: 'C9',
        showGridLines: false,
    }]

    // Wide exports print across pages without shrinking every date.
    records.pageSetup.fitToPage = false
    records.pageSetup.scale = 85
    records.pageSetup.printTitlesColumn = 'A:B'

    records.getCell('A5').value =
        '— = not in this meeting’s roster. ' +
        'Unmarked = no status recorded. ' +
        'Cell notes contain remarks.'

    records.getRow(1).hidden = true
    records.getRow(7).height = 34
    records.getRow(HEADER).height = 28

    const lastDate = records.getColumn(
        sessions.length + 2
    ).letter

    const identityColumn = sessions.length + 3
    const identityLetter = records.getColumn(identityColumn).letter

    const lastColumn = records.getColumn(
        sessions.length + 8
    ).letter

    // Hidden enrollment identity and calculated status totals.
    for (
        let column = identityColumn;
        column <= sessions.length + 8;
        column += 1
    ) {
        records.getColumn(column).hidden = true
    }

    summary.getColumn(10).hidden = true

    // Meeting information above each date.
    sessions.forEach((session, index) => {
        const column = index + 3
        const cancelled = session.status === 'cancelled'

        const meetingState = cancelled
            ? 'Cancelled'
            : session.locked_at
                ? 'Locked'
                : session.roster_initialized_at
                    ? 'Open'
                    : 'Not started'

        // Separate flag keeps cancelled columns out of calculations.
        records.getRow(1).getCell(column).value =
            cancelled ? 'Cancelled' : 'Included'

        const meta = records.getRow(7).getCell(column)

        meta.value =
            `${session.period === 'final' ? 'Final' : 'Midterm'}` +
            ` · Meeting ${session.session_number}\n${meetingState}`

        meta.font = {
            name: 'Arial',
            size: 10,
            color: { argb: colors.ink },
        }

        meta.fill = fill(
            cancelled ? 'FFE2E8F0' : 'FFE6EEF9'
        )

        meta.alignment = {
            horizontal: 'center',
            vertical: 'middle',
            wrapText: true,
        }

        records.getRow(HEADER).getCell(column).numFmt =
            'mmm d, yyyy'
    })

    // One row per student.
    for (const student of sorted) {
        const attendanceValues = sessions.map((session) => {
            const record = student.marks.get(String(session.id))

            if (record) return label(record.status)

            return session.roster_initialized_at
                ? '—'
                : 'Not started'
        })

        const row = bodyRow(records, [
            String(student.user_id_no ?? ''),
            studentName(student),
            ...attendanceValues,
            String(student.student_subject_id),
            ...student.counts,
        ])

        const r = row.number

        row.getCell(1).numFmt = '@'
        row.getCell(identityColumn).numFmt = '@'

        row.getCell(2).alignment = {
            vertical: 'middle',
            wrapText: true,
        }

        row.height = Math.max(
            28,
            Math.ceil(studentName(student).length / 35) * 15
        )

        sessions.forEach((session, index) => {
            const cell = row.getCell(index + 3)

            cell.alignment = {
                horizontal: 'center',
                vertical: 'middle',
            }

            const remark = student.marks.get(
                String(session.id)
            )?.remarks

            if (remark) {
                cell.note = String(remark)
            }
        })

        // These hidden formulas feed the Student totals sheet.
        statuses.forEach(([name], index) => {
            row.getCell(identityColumn + 1 + index).value =
                formula(
                    `COUNTIFS(C${r}:${lastDate}${r},"${name}",` +
                    `$C$1:$${lastDate}$1,"<>Cancelled")`,
                    student.counts[index]
                )
        })
    }

    const lastStudent = HEADER + sorted.length

    const matrixRange = (column) =>
        `'Attendance records'!$${column}$${FIRST}:` +
        `$${column}$${lastStudent}`

    // Summary matches enrollment IDs, so sorting either sheet is safe.
    for (const student of sorted) {
        const row = bodyRow(summary, [
            String(student.user_id_no ?? ''),
            studentName(student),
            ...student.counts,
            0,
            null,
            String(student.student_subject_id),
        ])

        const r = row.number

        statuses.forEach((_, index) => {
            const countColumn = records.getColumn(
                identityColumn + 1 + index
            ).letter

            row.getCell(index + 3).value = formula(
                `SUMIFS(${matrixRange(countColumn)},` +
                `${matrixRange(identityLetter)},$J${r})`,
                student.counts[index]
            )
        })

        const counted =
            student.counts[0] +
            student.counts[1] +
            student.counts[2]

        row.getCell(8).value = formula(
            `SUM(C${r}:E${r})`,
            counted
        )

        row.getCell(9).value = formula(
            `IF(H${r}=0,"",SUM(C${r}:D${r})/H${r})`,
            counted
                ? (student.counts[0] + student.counts[1]) / counted
                : ''
        )

        row.getCell(1).numFmt = '@'
        row.getCell(10).numFmt = '@'

        row.getCell(2).alignment = {
            vertical: 'middle',
            wrapText: true,
        }

        row.height = Math.max(
            28,
            Math.ceil(studentName(student).length / 35) * 15
        )

        for (let column = 3; column <= 9; column += 1) {
            row.getCell(column).alignment = {
                horizontal: 'right',
                vertical: 'middle',
            }
        }

        row.getCell(9).numFmt = '0%'
        row.getCell(9).font = {
            name: 'Arial',
            size: 10,
            bold: true,
            color: { argb: colors.blue },
        }
    }

    if (sorted.length) {
        const totals = statuses.map((_, index) =>
            sorted.reduce(
                (sum, student) => sum + student.counts[index],
                0
            )
        )

        const counted = totals[0] + totals[1] + totals[2]

        const total = bodyRow(summary, [
            'Total student-meetings',
            null,
            ...totals,
            counted,
            null,
        ])

        const r = total.number

        summary.mergeCells(`A${r}:B${r}`)

        for (let column = 3; column <= 8; column += 1) {
            const letter = summary.getColumn(column).letter

            total.getCell(column).value = formula(
                `SUM(${letter}${FIRST}:${letter}${lastStudent})`,
                column === 8 ? counted : totals[column - 3]
            )
        }

        total.getCell(9).value = formula(
            `IF(H${r}=0,"",SUM(C${r}:D${r})/H${r})`,
            counted ? (totals[0] + totals[1]) / counted : ''
        )

        total.getCell(9).numFmt = '0%'

        total.eachCell((cell, column) => {
            cell.font = {
                name: 'Arial',
                size: 10,
                bold: true,
                color: { argb: colors.navy },
            }

            cell.fill = fill('FFE6EEF9')
            cell.alignment = {
                horizontal: column >= 3 ? 'right' : 'left',
                vertical: 'middle',
            }
        })

        // Include hidden identity/count columns when sorting.
        summary.autoFilter = `A${HEADER}:J${lastStudent}`
        records.autoFilter =
            `A${HEADER}:${lastColumn}${lastStudent}`

        // Color the entire student-by-date attendance area.
        statuses.forEach(([name, background, foreground]) => {
            records.addConditionalFormatting({
                ref: `C${FIRST}:${lastDate}${lastStudent}`,
                rules: [{
                    type: 'expression',
                    formulae: [`C${FIRST}="${name}"`],
                    style: {
                        fill: fill(background),
                        font: {
                            bold: true,
                            color: { argb: foreground },
                        },
                    },
                }],
            })
        })
    } else {
        for (const sheet of [records, summary]) {
            sheet.getCell(`A${FIRST}`).value =
                'No captured students in this range.'
        }
    }

    statuses.forEach(([, , foreground], index) => {
        summary.getRow(HEADER).getCell(index + 3).fill =
            fill(foreground)
    })

    summary.pageSetup.printArea = `A1:I${summary.rowCount}`
    records.pageSetup.printArea =
        `A1:${lastDate}${records.rowCount}`

    const pointPeriods = periodsWithPoints(data, sessions)
    if (pointPeriods.length) {
        const rateRows = addPointsSheet(workbook, data, sessions, sorted, pointPeriods)
        addPointsByMeetingSheet(workbook, data, sessions, sorted, rateRows)
    }

    return workbook
}

// Statuses that can earn points, and their column in the student counts.
const POINT_STATUSES = [
    ['present', 'Present', 0],
    ['late', 'Late', 1],
    ['excused', 'Excused', 3],
]

const POINT_PERIODS = [['midterm', 'Midterm'], ['final', 'Final']]

const pointValue = (value) =>
    value === null || value === undefined || value === '' ? null : Number(value)

// One period's { present, late, excused }. Points are kept per grading period.
const periodPoints = (points, period) => points?.[period] ?? null

export function usesPoints(points) {
    return Boolean(points) && POINT_STATUSES.some(([key]) => pointValue(points[key]) !== null)
}

/**
 * The grading periods the Points sheet covers: those in the export that have meetings,
 * or none when no such period has points set.
 */
function periodsWithPoints(data, sessions) {
    const exported = POINT_PERIODS.map(([period]) => period).filter((period) =>
        ((data.period || 'all') === 'all' || data.period === period) &&
        sessions.some((session) => session.period === period)
    )
    return exported.some((period) => usesPoints(periodPoints(data.points, period))) ? exported : []
}

const pointsText = (value) =>
    value === null ? 'none' : `${value} ${value === 1 ? 'point' : 'points'}`

/**
 * "Points": what each student earned, from each grading period's points per mark.
 * The yellow rows hold the points per mark (row 7, or rows 6 and 7 for Midterm and
 * Final); the formulas read them and their own row, so sorting is safe and changing
 * a yellow cell recalculates the sheet. Cancelled meetings never count.
 */
function addPointsSheet(workbook, data, sessions, students, periods) {
    const split = periods.length === 2
    // Each period's points per mark and the row holding them.
    const rateRows = periods.map((period, index) => ({
        period,
        name:POINT_PERIODS.find(([value]) => value === period)[1],
        row: split ? 6 + index : 7,
        rates: POINT_STATUSES.map(([key]) => pointValue(periodPoints(data.points, period)?.[key])),
    }))

    const headers = [
        'Student ID',
        'Student name',
        ...POINT_STATUSES.map(([, name]) => name),
        'Points',
        ...(split ? ['Midterm points', 'Final points'] : []),
        'Enrollment ID',
    ]
    const sheet = setupSheet(
        workbook,
        'Points',
        'Attendance points',
        headers,
        [20, 40, 11, 11, 11, 12, ...(split ? [15, 15] : []), 20],
        data
    )
    sheet.views = [{ state: 'frozen', xSplit: 2, ySplit: HEADER, showGridLines: false }]

    sheet.getCell('A5').value =
        (split
            ? 'Points = Midterm points + Final points; each period uses its own points per mark. '
            : 'Points = Present × points + Late × points + Excused × points. ') +
        'Absent and unmarked earn none. Cancelled meetings are excluded. Change a yellow cell to recalculate.'
    sheet.getCell('A6').value = split ? null :
        `${rateRows[0].name} points per mark: ` +
        POINT_STATUSES.map(([, name], index) => `${name} ${pointsText(rateRows[0].rates[index])}`).join(' · ') + '.'

    // Points per mark, read by every formula below.
    for (const { name, row: number, rates } of rateRows) {
        const rateRow = sheet.getRow(number)
        rateRow.height = 22
        rateRow.getCell(2).value = `${name} points per mark`
        rateRow.getCell(2).alignment = { horizontal: 'right', vertical: 'middle' }
        rateRow.getCell(2).font = { name: 'Arial', size: 10, bold: true, color: { argb: colors.navy } }
        POINT_STATUSES.forEach((_, index) => {
            const cell = rateRow.getCell(index + 3)
            cell.value = rates[index]
            cell.fill = fill('FFFEF9C3')
            cell.alignment = { horizontal: 'right', vertical: 'middle' }
            cell.font = { name: 'Arial', size: 10, bold: true, color: { argb: colors.ink } }
            cell.border = { bottom: { style: 'thin', color: { argb: colors.line } } }
        })
    }

    const identityColumn = headers.length
    // Hidden per-period counts (Present, Late, Excused for midterm, then final).
    const periodColumn = (periodIndex, statusIndex) => identityColumn + 1 + periodIndex * 3 + statusIndex
    if (split) {
        for (let column = identityColumn; column <= periodColumn(1, 2); column += 1) {
            sheet.getColumn(column).hidden = true
        }
    } else {
        sheet.getColumn(identityColumn).hidden = true
    }

    const letter = (column) => sheet.getColumn(column).letter
    const earned = (counts, rates) => counts.reduce((sum, count, index) => sum + count * (rates[index] ?? 0), 0)
    // Count columns × that period's points per mark (absolute row).
    const pointsFormula = (r, columns, rateRow) =>
        columns.map((column, index) => `${letter(column)}${r}*$${letter(index + 3)}$${rateRow}`).join('+')

    for (const student of students) {
        const counts = POINT_STATUSES.map(([, , countIndex]) => student.counts[countIndex])
        const byPeriod = periods.map((period) => POINT_STATUSES.map(([, name]) =>
            sessions.filter((session) =>
                session.period === period &&
                session.status !== 'cancelled' &&
                label(student.marks.get(String(session.id))?.status) === name
            ).length
        ))
        const periodTotals = byPeriod.map((periodCounts, index) => earned(periodCounts, rateRows[index].rates))

        const row = bodyRow(sheet, [
            String(student.user_id_no ?? ''),
            studentName(student),
            ...counts,
            0,
            ...(split ? [0, 0] : []),
            String(student.student_subject_id),
            ...(split ? byPeriod.flat() : []),
        ])
        const r = row.number

        if (split) {
            byPeriod.forEach((_, periodIndex) => {
                row.getCell(7 + periodIndex).value = formula(
                    pointsFormula(r, [0, 1, 2].map((statusIndex) => periodColumn(periodIndex, statusIndex)), rateRows[periodIndex].row),
                    periodTotals[periodIndex]
                )
            })
            row.getCell(6).value = formula(`G${r}+H${r}`, periodTotals[0] + periodTotals[1])
        } else {
            row.getCell(6).value = formula(pointsFormula(r, [3, 4, 5], rateRows[0].row), periodTotals[0])
        }

        row.getCell(1).numFmt = '@'
        row.getCell(identityColumn).numFmt = '@'
        row.getCell(2).alignment = { vertical: 'middle', wrapText: true }
        row.height = Math.max(28, Math.ceil(studentName(student).length / 35) * 15)
        for (let column = 3; column < identityColumn; column += 1) {
            row.getCell(column).alignment = { horizontal: 'right', vertical: 'middle' }
        }
        for (let column = 6; column < identityColumn; column += 1) {
            row.getCell(column).font = { name: 'Arial', size: 10, bold: true, color: { argb: colors.blue } }
        }
    }

    const lastStudent = HEADER + students.length
    if (students.length) {
        sheet.autoFilter = `A${HEADER}:${letter(sheet.columnCount)}${lastStudent}`
    } else {
        sheet.getCell(`A${FIRST}`).value = 'No captured students in this range.'
    }
    sheet.pageSetup.printArea = `A1:${letter(identityColumn - 1)}${Math.max(sheet.rowCount, FIRST)}`

    return rateRows
}

/**
 * "Points by meeting": the attendance records again, but each cell is the points
 * that mark earned instead of Present, Late, Absent or Excused. No points is 0:
 * absent, unmarked, a status without points, not in that meeting's roster, and
 * cancelled meetings. Earning cells read the yellow points-per-mark cells on the
 * Points sheet, so changing those recalculates this sheet too, and sorting is safe.
 */
function addPointsByMeetingSheet(workbook, data, sessions, students, rateRows) {
    const sheet = setupSheet(
        workbook,
        'Points by meeting',
        'Attendance points by meeting',
        [
            'Student ID',
            'Student name',
            ...sessions.map((session) => dateValue(session.attendance_date)),
            'Total points',
            'Enrollment ID',
        ],
        [20, 40, ...sessions.map(() => 14), 14, 20],
        data
    )
    sheet.views = [{ state: 'frozen', xSplit: 2, ySplit: HEADER, topLeftCell: 'C9', activeCell: 'C9', showGridLines: false }]
    sheet.pageSetup.fitToPage = false
    sheet.pageSetup.scale = 85
    sheet.pageSetup.printTitlesColumn = 'A:B'

    sheet.getCell('A5').value =
        'Each cell is the points that mark earned, from the yellow points per mark on the Points sheet. ' +
        'No points = 0 (absent, unmarked, a status without points, not in the roster, or a cancelled meeting).'
    sheet.getCell('A6').value = 'Cell notes contain remarks. Total points matches the Points sheet.'
    sheet.getRow(7).height = 34
    sheet.getRow(HEADER).height = 28

    const letter = (column) => sheet.getColumn(column).letter
    const lastDate = letter(sessions.length + 2)
    const totalColumn = sessions.length + 3
    const identityColumn = sessions.length + 4
    sheet.getColumn(identityColumn).hidden = true

    // Each status's points-per-mark cell on the Points sheet, by period.
    const rateCell = (period, status) => {
        const rateRow = rateRows.find((item) => item.period === period)
        const index = POINT_STATUSES.findIndex(([key]) => key === status)
        if (!rateRow || index < 0) return null
        const rate = rateRow.rates[index]
        return { ref: `Points!$${letter(index + 3)}$${rateRow.row}`, rate: rate ?? 0 }
    }

    // Meeting information above each date.
    sessions.forEach((session, index) => {
        const cancelled = session.status === 'cancelled'
        const meta = sheet.getRow(7).getCell(index + 3)
        meta.value = `${session.period === 'final' ? 'Final' : 'Midterm'} · Meeting ${session.session_number}\n${meetingState(session)}`
        meta.font = { name: 'Arial', size: 10, color: { argb: colors.ink } }
        meta.fill = fill(cancelled ? 'FFE2E8F0' : 'FFE6EEF9')
        meta.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true }
        sheet.getRow(HEADER).getCell(index + 3).numFmt = 'mmm d, yyyy'
    })
    const totalHeader = sheet.getRow(7).getCell(totalColumn)
    totalHeader.value = 'Excludes cancelled'
    totalHeader.font = { name: 'Arial', size: 9, color: { argb: colors.muted } }
    totalHeader.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true }

    for (const student of students) {
        // Each meeting's points and, when it earned some, the rate cell it came from.
        const cells = sessions.map((session) => {
            const record = student.marks.get(String(session.id))
            if (!record || session.status === 'cancelled') return { points: 0 }
            const source = rateCell(session.period, record.status)
            return source ? { points: source.rate, ref: source.ref } : { points: 0 }
        })
        const total = cells.reduce((sum, cell) => sum + cell.points, 0)

        const row = bodyRow(sheet, [
            String(student.user_id_no ?? ''),
            studentName(student),
            ...cells.map((cell) => cell.points),
            0,
            String(student.student_subject_id),
        ])
        const r = row.number

        row.getCell(1).numFmt = '@'
        row.getCell(identityColumn).numFmt = '@'
        row.getCell(2).alignment = { vertical: 'middle', wrapText: true }
        row.height = Math.max(28, Math.ceil(studentName(student).length / 35) * 15)

        cells.forEach((cell, index) => {
            const target = row.getCell(index + 3)
            if (cell.ref) target.value = formula(cell.ref, cell.points)
            target.alignment = { horizontal: 'center', vertical: 'middle' }
            const remark = student.marks.get(String(sessions[index].id))?.remarks
            if (remark) target.note = String(remark)
        })

        const totalCell = row.getCell(totalColumn)
        totalCell.value = formula(`SUM(C${r}:${lastDate}${r})`, total)
        totalCell.alignment = { horizontal: 'right', vertical: 'middle' }
        totalCell.font = { name: 'Arial', size: 10, bold: true, color: { argb: colors.blue } }
    }

    const lastStudent = HEADER + students.length
    if (students.length) {
        sheet.autoFilter = `A${HEADER}:${letter(identityColumn)}${lastStudent}`
        // Points earned stand out; zeros stay quiet.
        sheet.addConditionalFormatting({
            ref: `C${FIRST}:${lastDate}${lastStudent}`,
            rules: [
                { type: 'cellIs', operator: 'greaterThan', formulae: ['0'], style: { fill: fill('FFDCFCE7'), font: { bold: true, color: { argb: 'FF166534' } } } },
                { type: 'cellIs', operator: 'equal', formulae: ['0'], style: { font: { color: { argb: colors.muted } } } },
            ],
        })
    } else {
        sheet.getCell(`A${FIRST}`).value = 'No captured students in this range.'
    }
    sheet.pageSetup.printArea = `A1:${letter(totalColumn)}${Math.max(sheet.rowCount, FIRST)}`

    return sheet
}

export function downloadAttendanceWorkbook(bytes, data, section) {
    const blob = new Blob([bytes], {
        type:
            'application/vnd.openxmlformats-officedocument.' +
            'spreadsheetml.sheet',
    })

    const url = URL.createObjectURL(blob)
    const anchor = document.createElement('a')

    anchor.href = url
    anchor.download =
        `${section}-` +
        `${data.date || 'all-dates'}-` +
        `${data.period || 'all'}.xlsx`

    document.body.appendChild(anchor)
    anchor.click()
    anchor.remove()

    setTimeout(() => URL.revokeObjectURL(url), 10000)
}