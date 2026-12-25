# Dashboard

[Back to the list of pages](README.md) · [Rules for every request](basics.md)

The first screen a teacher sees: today's classes, what's waiting, and students who are absent too
often. Only for teachers; a student gets `403`.

---

## `GET /api/v1/dashboard`

**Returns** `200`

```json
{
  "drop_after": 3,
  "today": [
    {
      "class": {
        "id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j",
        "subject_code": "IT 201",
        "title": "Data Structures and Algorithms",
        "section": "BSIT-2A"
      },
      "start_time": "10:00",
      "attendance": {
        "status": "not_taken",
        "meeting_id": null,
        "unmarked": 0,
        "present": 0,
        "absent": 0
      },
      "web": "/classes/classroom/eb1e…?tab=attendance"
    }
  ],
  "todo": [
    {
      "type": "grades_returned",
      "period": "final",
      "class": {
        "id": "cls_01m1qz7k5d2p7y6f1s9g3b8a4e",
        "subject_code": "IT 202",
        "title": "Web Systems and Technologies",
        "section": "BSIT-2A"
      },
      "reason": "Two students have no grade yet.",
      "web": "/classes/classroom/e29c…?tab=grades"
    },
    {
      "type": "grades_late",
      "period": "midterm",
      "closed_at": "2026-10-16T17:00:00+08:00",
      "classes": [
        {
          "id": "nstp_01m1qz8a4s7d0f3g6h9j2k5l8z",
          "subject_code": "NSTP",
          "title": "NSTP – CWTS",
          "section": "CWTS-A",
          "web": "/classes/nstp-classroom/ef2d…?tab=grades"
        }
      ],
      "submitted": 2,
      "total": 3
    },
    {
      "type": "grades_due",
      "period": "final",
      "closes_at": "2026-12-18T17:00:00+08:00",
      "classes": [
        {
          "id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j",
          "subject_code": "IT 201",
          "title": "Data Structures and Algorithms",
          "section": "BSIT-2A",
          "web": "/classes/classroom/eb1e…?tab=grades"
        },
        {
          "id": "nstp_01m1qz8a4s7d0f3g6h9j2k5l8z",
          "subject_code": "NSTP",
          "title": "NSTP – CWTS",
          "section": "CWTS-A",
          "web": "/classes/nstp-classroom/ef2d…?tab=grades"
        }
      ],
      "submitted": 0,
      "total": 3
    },
    {
      "type": "to_grade",
      "class": {
        "id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j",
        "subject_code": "IT 201",
        "title": "Data Structures and Algorithms",
        "section": "BSIT-2A"
      },
      "assignment_id": 61,
      "title": "Lab 4: Stacks",
      "count": 2,
      "web": "/classes/classroom/eb1e…/assignments/61"
    },
    {
      "type": "attendance",
      "class": {
        "id": "cls_01m1qz7k5d2p7y6f1s9g3b8a4e",
        "subject_code": "IT 202",
        "title": "Web Systems and Technologies",
        "section": "BSIT-2A"
      },
      "date": "2026-12-09",
      "number": 1,
      "count": 3,
      "meeting_id": 4,
      "web": "/classes/classroom/e29c…?tab=attendance"
    }
  ],
  "watch": [
    {
      "student_subject_id": 503,
      "name": "Carlo B. Diaz",
      "class": {
        "id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j",
        "subject_code": "IT 201",
        "title": "Data Structures and Algorithms",
        "section": "BSIT-2A"
      },
      "dates": ["2026-12-03", "2026-12-08"],
      "reached_limit": false,
      "email": "carlo.diaz@example.edu",
      "phone": "09000000000",
      "notified_at": null,
      "notice": {
        "title": "Absences in Data Structures and Algorithms",
        "body": "You’ve missed 2 meetings of Data Structures and Algorithms (BSIT-2A) in a row: Dec 3 and Dec 8. One more absence in a row and you’ll be dropped from the class. Please talk to your teacher."
      },
      "web": "/classes/classroom/eb1e…?tab=attendance"
    }
  ],
  "classes": [
    {
      "id": "nstp_01m1qz8a4s7d0f3g6h9j2k5l8z",
      "subject_code": "NSTP",
      "title": "NSTP – CWTS",
      "section": "CWTS-A",
      "students": 2,
      "attendance_rate": null,
      "to_grade": 0,
      "at_risk": 0
    },
    {
      "id": "cls_01m1qz7k5d2p7y6f1s9g3b8a4e",
      "subject_code": "IT 202",
      "title": "Web Systems and Technologies",
      "section": "BSIT-2A",
      "students": 3,
      "attendance_rate": null,
      "to_grade": 0,
      "at_risk": 0
    },
    {
      "id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j",
      "subject_code": "IT 201",
      "title": "Data Structures and Algorithms",
      "section": "BSIT-2A",
      "students": 3,
      "attendance_rate": 75,
      "to_grade": 2,
      "at_risk": 1
    }
  ]
}
```

Every `class` in here has the same four fields: `id` (the [class ID](basics.md#ids), or `null`
when it isn't on the Classes tab), `subject_code`, `title` and `section`.

Every `web` is the page for it on your website, a path that starts with `/`. The app opens it when
it can't show the thing itself.

| Field | Meaning |
|---|---|
| `drop_after` | How many absences in a row get a student dropped |
| `today` | Today's meetings, in order of time |
| `todo` | What's waiting on the teacher, most urgent first |
| `watch` | Students with absences in a row, the most first |
| `classes` | All the teacher's classes, the one that meets next first |

**`today`**

| Field | Meaning |
|---|---|
| `start_time` | `HH:MM`, or `null` |
| `attendance` | `null` for an NSTP class, or a class without students |
| `attendance.status` | `not_taken`, `unmarked` (some students aren't marked), `taken` or `cancelled` |
| `attendance.meeting_id` | [The meeting](attendance.md) to open, or `null` when it isn't added yet |
| `attendance.unmarked`, `present`, `absent` | How many students. Late counts as present. |

**`todo`** has five kinds, told apart by `type`:

| `type` | Meaning | Its other fields |
|---|---|---|
| `grades_returned` | Grades were sent back | `period`, `class`, `reason`, `web` |
| `grades_late` | Not submitted, and the time to enter them is over | `period`, `closed_at`, `classes` (each with `web`), `submitted`, `total` |
| `grades_due` | Not submitted yet | `period`, `closes_at`, `classes` (each with `web`), `submitted`, `total` |
| `attendance` | Students without a mark | `class`, `meeting_id`, `date`, `number`, `count` (or `null`), `web` |
| `to_grade` | Work waiting for a score | `class`, `assignment_id`, `title`, `count`, `web` |

`submitted` and `total` are numbers of classes. Leave out kinds you don't have.

**`watch`** starts one absence before the limit. A present, late or excused mark ends the row;
meetings without a mark are skipped.

| Field | Meaning |
|---|---|
| `student_subject_id` | [The student in this class](basics.md#ids) |
| `name` | The student's name |
| `dates` | The absences in a row, oldest first |
| `reached_limit` | They have as many as `drop_after` |
| `email`, `phone` | For the teacher to reach them, or `null` |
| `notified_at` | When they got a notice about these absences, or `null` |
| `notice` | The `title` and `body` that a notice would have, for the teacher to read first |

**`classes`**

| Field | Meaning |
|---|---|
| `students` | How many |
| `attendance_rate` | A percentage, or `null` when no attendance was taken |
| `to_grade` | How many turned-in works wait for a score |
| `at_risk` | How many of its students are in `watch` |

---

## `POST /api/v1/dashboard/students/{studentSubjectId}/absence-notice`

Sends a student from `watch` an [alert](alerts.md) about their absences. No body.

Send it **once** for the same absences. After another absence, a new one can be sent.

**Returns** `200`

```json
{
  "sent": true,
  "notified_at": "2026-12-10T10:20:00+08:00"
}
```

| Field | Meaning |
|---|---|
| `sent` | `false`: they already had this notice, and nothing was sent |
| `notified_at` | When they got it |

**Errors:** `404` when there's no such student, `403` when it isn't the teacher's class, `422` when
they no longer have absences in a row or were dropped.
