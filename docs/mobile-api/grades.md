# Grades

[Back to the list of pages](README.md) · [Rules for every request](basics.md)

Grades go from 1.0 (highest) to 5.0 with one decimal. 0.0 means the student dropped the class.

**The final rating** comes from both grades: a 0.0 in either one is 0.0 (dropped). Otherwise it's
the average, where 3.0 to 3.09 becomes 3.0 and anything higher becomes 5.0 (failed).

---

## A student's grades

> **A grade that the student may not see yet must never be sent.** Send `null` and a status
> instead. Hiding it in the app isn't enough: anyone can read what a server sends.

A student sees a grade when both are true:

1. The registrar released that period's grades.
2. The student has evaluated the class's instructor. Without an [evaluation](evaluation.md) in
   your school, leave this one out. Here, summer classes and NSTP don't need it either.

---

## `GET /api/v1/grades`

**For** students. Every semester they were enrolled, newest first.

**Returns** `200`

```json
{
  "needs_details": false,
  "semesters": [
    {
      "id": "301",
      "semester": "First",
      "start_year": 2026,
      "end_year": 2027,
      "year_level": "Second Year",
      "section": "A",
      "old": false,
      "subjects": [
        {
          "id": 501,
          "subject_code": "IT 201",
          "title": "Data Structures and Algorithms",
          "units": 3,
          "instructor": "Maria E. Santos",
          "midterm": "1.5",
          "final": null,
          "rating": null,
          "status": "pending",
          "can_evaluate": false
        },
        {
          "id": 511,
          "subject_code": "IT 202",
          "title": "Web Systems and Technologies",
          "units": 3,
          "instructor": "Maria E. Santos",
          "midterm": "1.7",
          "final": null,
          "rating": null,
          "status": "pending",
          "can_evaluate": false
        },
        {
          "id": 521,
          "subject_code": "GE 5",
          "title": "Science, Technology and Society",
          "units": 3,
          "instructor": "Jose P. Garcia",
          "midterm": null,
          "final": null,
          "rating": null,
          "status": "evaluation_required",
          "can_evaluate": true
        },
        {
          "id": 531,
          "subject_code": "NSTP 1",
          "title": "National Service Training Program 1",
          "units": 3,
          "instructor": "Maria E. Santos",
          "midterm": null,
          "final": null,
          "rating": null,
          "status": "pending",
          "can_evaluate": false
        }
      ]
    },
    {
      "id": "291",
      "semester": "Second",
      "start_year": 2025,
      "end_year": 2026,
      "year_level": "First Year",
      "section": "A",
      "old": false,
      "subjects": [
        {
          "id": 425,
          "subject_code": "IT 102",
          "title": "Computer Programming 2",
          "units": 3,
          "instructor": "Jose P. Garcia",
          "midterm": "1.4",
          "final": "1.6",
          "rating": "1.5",
          "status": "passed",
          "can_evaluate": false
        }
      ]
    },
    {
      "id": "old_1",
      "semester": "First",
      "start_year": 2025,
      "end_year": 2026,
      "year_level": "First Year",
      "section": null,
      "old": true,
      "subjects": [
        {
          "id": 1,
          "subject_code": "IT 101",
          "title": "Introduction to Computing",
          "units": 3,
          "instructor": null,
          "midterm": null,
          "final": null,
          "rating": "1.5",
          "status": "passed",
          "can_evaluate": false
        }
      ]
    }
  ]
}
```

| Field | Meaning |
|---|---|
| `needs_details` | `true`: the student must fill in their personal details on the website first. The app says so, and opens `/enrollment-record` there. Send `false` if you don't need this. |
| `semesters` | Empty when there's nothing yet |
| `semesters[].id` | Any text, different for each semester |
| `semesters[].semester`, `start_year`, `end_year` | Such as `First`, `2026`, `2027` |
| `semesters[].year_level`, `section` | Or `null` |
| `semesters[].old` | From an older system: one grade for each subject, in `rating` |
| `subjects[].id` | The student's place in that class |
| `subjects[].subject_code`, `title`, `units` | `units` can be `null` |
| `subjects[].instructor` | Or `null` |
| `subjects[].midterm`, `final` | As **text** with one decimal, such as `"1.5"`. `null` when there's none, or when they may not see it yet. |
| `subjects[].rating` | The final rating, also as text. `null` until both grades can be seen. |
| `subjects[].status` | See below |
| `subjects[].can_evaluate` | The instructor can be evaluated now. The app then opens [the evaluation](evaluation.md) with this subject's `id`. |

| `status` | Meaning |
|---|---|
| `passed` | A rating up to 3.0 |
| `failed` | A rating above 3.0 |
| `dropped` | A 0.0 |
| `pending` | No rating yet |
| `evaluation_required` | The student must evaluate the instructor first |

**Errors:** `403` for a teacher.

---

## `GET /api/v1/grades/new`

**For** students. How many grades were released in the last 14 days, for a line on Home. Only
counts, never the grades.

**Returns** `200`

```json
{
  "midterm": 1,
  "final": 0,
  "visible": 0,
  "to_evaluate": 1,
  "evaluation_open": true
}
```

| Field | Meaning |
|---|---|
| `midterm`, `final` | How many of each were released |
| `visible` | How many of those the student can already see |
| `to_evaluate` | How many instructors to evaluate before the rest can be seen |
| `evaluation_open` | An evaluation is open now |

**Errors:** `403` for a teacher.

---

## A teacher's grades

The requests below are only for the class's teacher; a student gets `403`. NSTP classes have them
too, except changing released grades.

Each grading period goes through these steps:

| `status` | Meaning | Next |
|---|---|---|
| `draft` | The teacher is entering grades | Submit |
| `submitted` | Waiting for the reviewer (the program head, the GenEd coordinator or the NSTP director) | The reviewer verifies or sends back, or the teacher unsubmits |
| `rejected` | Sent back, with a reason. The teacher can change the grades at any time. | Submit again |
| `verified` | Checked, waiting for the registrar | The registrar releases them |
| `deployed` | Released: students can see them | Only with [a change request](#changing-released-grades) |

The registrar also sets **when grades can be entered**: a day and time it opens and closes. After
it closes, grades can still be submitted, but late, and they can't be changed anymore.

Verifying, sending back, releasing and approving happen on the website, not in the app.

---

## `GET /api/v1/classes/{classId}/grades`

**Returns** `200`. This is the grade sheet; every request below answers with it too.

```json
{
  "reviewer": "program head",
  "periods": {
    "midterm": {
      "status": "deployed",
      "submitted_at": "2026-10-15T14:20:00+08:00",
      "verified_at": "2026-10-19T09:05:00+08:00",
      "released_at": "2026-10-23T16:00:00+08:00",
      "reason": null,
      "upload": {
        "status": "closed",
        "opens_at": "2026-10-05T08:00:00+08:00",
        "closes_at": "2026-10-16T17:00:00+08:00",
        "more_time": false
      },
      "can_edit": false,
      "locked_reason": "Midterm grades are released. Send an edit request to change them.",
      "can_submit": false,
      "can_unsubmit": false,
      "late": false,
      "can_request_change": true,
      "change_request": null
    },
    "final": {
      "status": "draft",
      "submitted_at": null,
      "verified_at": null,
      "released_at": null,
      "reason": null,
      "upload": {
        "status": "open",
        "opens_at": "2026-12-07T08:00:00+08:00",
        "closes_at": "2026-12-18T17:00:00+08:00",
        "more_time": false
      },
      "can_edit": true,
      "locked_reason": null,
      "can_submit": true,
      "can_unsubmit": false,
      "late": false,
      "can_request_change": false,
      "change_request": null
    }
  },
  "students": [
    {
      "student_subject_id": 501,
      "id_number": "2025-00101",
      "name": "Juan D. Dela Cruz",
      "first_name": "Juan",
      "middle_name": "D.",
      "last_name": "Dela Cruz",
      "midterm": 1.5,
      "final": null,
      "rating": null
    },
    {
      "student_subject_id": 503,
      "id_number": "2025-00103",
      "name": "Carlo B. Diaz",
      "first_name": "Carlo",
      "middle_name": "B.",
      "last_name": "Diaz",
      "midterm": 2.5,
      "final": null,
      "rating": null
    },
    {
      "student_subject_id": 502,
      "id_number": "2025-00102",
      "name": "Ana M. Reyes",
      "first_name": "Ana",
      "middle_name": "M.",
      "last_name": "Reyes",
      "midterm": 1.8,
      "final": null,
      "rating": null
    }
  ],
  "web": "/classes/classroom/eb1e…?tab=grades"
}
```

| Field | Meaning |
|---|---|
| `reviewer` | Who checks the grades, for a sentence like "The program head checks them next": `program head`, or `GenEd coordinator` or `NSTP director` for a teacher of theirs. An NSTP section always has `NSTP director`. |
| `periods.midterm`, `periods.final` | Each period with the fields below |
| `status` | One of the five steps above |
| `submitted_at`, `verified_at`, `released_at` | Or `null` |
| `reason` | Why they were sent back, or `null` |
| `upload.status` | When grades can be entered: `not_set`, `scheduled`, `open` or `closed` |
| `upload.opens_at`, `upload.closes_at` | Or `null` |
| `upload.more_time` | `true` when upload has closed for everyone else, and the registrar gave this teacher until `closes_at`. They can enter and submit, but not unsubmit. |
| `can_edit` | Grades can be entered now |
| `locked_reason` | Why not, in one sentence for the teacher. `null` when they can. |
| `can_submit`, `can_unsubmit` | Which button to show. `can_submit` can be `true` while grades are missing: the app counts those itself. |
| `late` | Submitting now would be late |
| `can_request_change` | The teacher can ask to change released grades |
| `change_request` | The latest one, or `null`: `id`, `status`, `requested_at`, and the `reason` when it was turned down |
| `students` | Everyone, by last name. Dropped students too: they get 0.0. |
| `students[].student_subject_id` | [The student in this class](basics.md#ids) |
| `students[].id_number`, `name`, `first_name`, `middle_name`, `last_name` | The parts of the name can be `null` |
| `students[].midterm`, `students[].final` | As **numbers** here, or `null` |
| `students[].rating` | The official rating, saved when the final grades were released. `null` before that; the app works out a preview itself. |
| `web` | The class's grades page on your website, for printing and Excel. A path that starts with `/`. |

The app shows and hides its buttons by these fields. Your server must still check the same rules
again on every request.

---

## `PUT /api/v1/classes/{classId}/grades/{period}`

Saves some students' grades as a draft. `{period}` is `midterm` or `final`. The app sends them a
moment after they're typed.

**Body**

```json
{
  "actor_id": 12,
  "grades": [
    { "student_subject_id": 501, "grade": 1.3, "was": null },
    { "student_subject_id": 502, "grade": 1.8, "was": null }
  ]
}
```

| Field | Meaning |
|---|---|
| `actor_id` | [The person who typed them](basics.md#actor_id-whose-change-is-it) |
| `grades` | Up to 200 |
| `grades[].grade` | The new grade, or `null` to take it away |
| `grades[].was` | The grade that was on the screen before, or `null` |

When a student's saved grade is neither `was` nor the new one, someone changed it somewhere else.
Leave it as it is and put the student in `conflicts`. Save the others.

**Returns** `200`: the grade sheet, and `conflicts`. This one kept student 502's grade:

```json
{
  "reviewer": "program head",
  "periods": {
    "midterm": {
      "status": "deployed",
      "submitted_at": "2026-10-15T14:20:00+08:00",
      "verified_at": "2026-10-19T09:05:00+08:00",
      "released_at": "2026-10-23T16:00:00+08:00",
      "reason": null,
      "upload": {
        "status": "closed",
        "opens_at": "2026-10-05T08:00:00+08:00",
        "closes_at": "2026-10-16T17:00:00+08:00",
        "more_time": false
      },
      "can_edit": false,
      "locked_reason": "Midterm grades are released. Send an edit request to change them.",
      "can_submit": false,
      "can_unsubmit": false,
      "late": false,
      "can_request_change": true,
      "change_request": null
    },
    "final": {
      "status": "draft",
      "submitted_at": null,
      "verified_at": null,
      "released_at": null,
      "reason": null,
      "upload": {
        "status": "open",
        "opens_at": "2026-12-07T08:00:00+08:00",
        "closes_at": "2026-12-18T17:00:00+08:00",
        "more_time": false
      },
      "can_edit": true,
      "locked_reason": null,
      "can_submit": true,
      "can_unsubmit": false,
      "late": false,
      "can_request_change": false,
      "change_request": null
    }
  },
  "students": [
    {
      "student_subject_id": 501,
      "id_number": "2025-00101",
      "name": "Juan D. Dela Cruz",
      "first_name": "Juan",
      "middle_name": "D.",
      "last_name": "Dela Cruz",
      "midterm": 1.5,
      "final": 1.3,
      "rating": null
    },
    {
      "student_subject_id": 503,
      "id_number": "2025-00103",
      "name": "Carlo B. Diaz",
      "first_name": "Carlo",
      "middle_name": "B.",
      "last_name": "Diaz",
      "midterm": 2.5,
      "final": null,
      "rating": null
    },
    {
      "student_subject_id": 502,
      "id_number": "2025-00102",
      "name": "Ana M. Reyes",
      "first_name": "Ana",
      "middle_name": "M.",
      "last_name": "Reyes",
      "midterm": 1.8,
      "final": 1.8,
      "rating": null
    }
  ],
  "web": "/classes/classroom/eb1e…?tab=grades",
  "conflicts": [502]
}
```

**Errors**

| Status | When |
|---|---|
| 409 | Grades can't be entered now. Say why in `message`. |
| 422 | A grade that isn't 0.0 or 1.0 to 5.0 with one decimal |
| 403 | `actor_id` is someone else |

```json
{
  "message": "Midterm grades are released. Send an edit request to change them."
}
```

---

## `POST /api/v1/classes/{classId}/grades/{period}/submit`

Hands the period in to the reviewer. Every student needs a grade first.

**Body**

```json
{
  "actor_id": 12
}
```

**Returns** `200`: the grade sheet.

**Errors:** `422` as `errors.grades` when grades are missing. `409` when it can't be submitted now,
for example because it already is.

```json
{
  "message": "1 student has no final grade yet.",
  "errors": { "grades": ["1 student has no final grade yet."] }
}
```

---

## `POST /api/v1/classes/{classId}/grades/{period}/unsubmit`

Takes the period back to a draft. Only while grades can still be entered, and before the reviewer
verified them.

**Body:** `actor_id`, as above.

**Returns** `200`: the grade sheet.

**Errors:** `409` when it's too late.

---

## Changing released grades

1. The teacher sends a request.
2. The registrar approves it or turns it down, on the website.
3. When it's approved, the teacher sends the new grades, **once**. They count right away.

A `change_request` has the status `pending`, `approved`, `rejected`, or `submitted` once the new
grades were sent. NSTP classes answer `404` to these three.

---

## `POST /api/v1/classes/{classId}/grades/{period}/change-requests`

Asks the registrar.

**Body:** `actor_id`, as above.

**Returns** `200`: the grade sheet. This is the period's `change_request`:

```json
{
  "change_request": {
    "id": 1,
    "status": "pending",
    "requested_at": "2026-12-10T10:20:00+08:00",
    "reason": null
  }
}
```

**Errors:** `409` when the grades aren't released, or there's already a request waiting or approved.

---

## `DELETE /api/v1/classes/{classId}/grades/{period}/change-requests/{requestId}`

Takes back a request that the registrar hasn't answered.

**Body:** `actor_id`, as above. (This `DELETE` has a body.)

**Returns** `200`: the grade sheet.

**Errors:** `409` when it was already answered, `404` when it's gone.

---

## `POST /api/v1/classes/{classId}/grades/{period}/change-requests/{requestId}/changes`

Sends the new grades for an approved request.

**Body:** only the grades that change.

```json
{
  "actor_id": 12,
  "grades": [{ "student_subject_id": 503, "grade": 2.3 }]
}
```

**Returns** `200`: the grade sheet with the new grades.

**Errors:** `409` when it isn't approved or was already used, `422` for a grade that can't be,
`404` when the request is gone.
