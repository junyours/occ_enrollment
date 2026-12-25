# Attendance

[Back to the list of pages](README.md) · [Rules for every request](basics.md)

Only for regular classes, not NSTP ones.

A teacher adds a **meeting** for a day and marks each student `present`, `late`, `absent` or
`excused`. A mark can also be `null`: not marked yet.

**How percentages are counted:** present and late, out of present, late and absent. Excused
and unmarked meetings don't count, and neither do cancelled ones.

---

## `GET /api/v1/classes/{classId}/attendance`

**For** students. Their own marks in the class.

**Returns** `200`

```json
{
  "periods": [
    {
      "period": "final",
      "label": "Final",
      "totals": {
        "present": 2,
        "late": 1,
        "absent": 0,
        "excused": 0,
        "unmarked": 0,
        "rate": 100
      },
      "meetings": [
        {
          "id": 3,
          "date": "2026-12-08",
          "number": 1,
          "status": "present",
          "time_in": null,
          "locked": false
        },
        {
          "id": 2,
          "date": "2026-12-03",
          "number": 1,
          "status": "late",
          "time_in": null,
          "locked": false
        },
        {
          "id": 1,
          "date": "2026-12-01",
          "number": 1,
          "status": "present",
          "time_in": null,
          "locked": false
        }
      ]
    }
  ]
}
```

| Field | Meaning |
|---|---|
| `periods` | One for each grading period that has meetings, Final first |
| `period`, `label` | `final` and `Final`, or `midterm` and `Midterm` |
| `totals` | How many of each mark, and how many `unmarked` |
| `totals.rate` | The percentage, a whole number. `null` when nothing counts yet. |
| `meetings` | Newest first, without cancelled ones |
| `meetings[].date` | The day |
| `meetings[].number` | `2` for a second meeting on the same day |
| `meetings[].status` | The mark, or `null` |
| `meetings[].time_in` | `HH:MM` they came in, or `null` |
| `meetings[].locked` | It can't be changed anymore |

**Errors:** `404` for a teacher.

---

## A teacher taking attendance

All the requests below are only for the class's teacher; a student gets `403`.

Most of them answer with the same thing: the **meeting** and all its students.

```json
{
  "meeting": {
    "id": 5,
    "date": "2026-12-10",
    "number": 1,
    "period": "final",
    "state": "open",
    "version": 2,
    "counts": {
      "total": 3,
      "present": 1,
      "late": 1,
      "absent": 1,
      "excused": 0,
      "unmarked": 0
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
      "status": "present",
      "remarks": null,
      "dropped": false,
      "attended": 4,
      "counted": 4
    },
    {
      "student_subject_id": 503,
      "id_number": "2025-00103",
      "name": "Carlo B. Diaz",
      "first_name": "Carlo",
      "middle_name": "B.",
      "last_name": "Diaz",
      "status": "absent",
      "remarks": null,
      "dropped": false,
      "attended": 1,
      "counted": 4
    },
    {
      "student_subject_id": 502,
      "id_number": "2025-00102",
      "name": "Ana M. Reyes",
      "first_name": "Ana",
      "middle_name": "M.",
      "last_name": "Reyes",
      "status": "late",
      "remarks": "Came at 10:25",
      "dropped": false,
      "attended": 3,
      "counted": 3
    }
  ]
}
```

| Field | Meaning |
|---|---|
| `meeting.id` | The meeting |
| `meeting.date`, `meeting.number` | The day, and `2` for a second meeting that day |
| `meeting.period` | `midterm` or `final` |
| `meeting.state` | `open`, `cancelled`, `locked`, or `not_started` (added without its students) |
| `meeting.version` | Goes up by 1 with every change |
| `meeting.counts` | How many students in `total`, and with each mark |
| `students` | By last name |
| `students[].student_subject_id` | [The student in this class](basics.md#ids) |
| `students[].id_number`, `name`, `first_name`, `middle_name`, `last_name` | The parts of the name can be `null` |
| `students[].status` | The mark, or `null` |
| `students[].remarks` | A short note, or `null` |
| `students[].dropped` | They dropped the class after this meeting was made |
| `students[].attended`, `students[].counted` | In this grading period: how often they were there, out of the meetings that count |

### Two rules for every change

- **`actor_id`** is [the person who made the change](basics.md#actor_id-whose-change-is-it).
  Someone else gets `403`.
- **`version`** is the meeting's version the app had on screen. When yours is higher, someone
  changed the meeting in the meantime: save nothing and answer `409`. The app then gets the
  meeting again, puts the teacher's own marks on top, and asks when both changed the same student.

```json
{
  "message": "Attendance changed elsewhere. Review the latest records before syncing your pending changes."
}
```

A locked meeting answers `423` to every change:

```json
{
  "message": "This meeting is permanently locked."
}
```

---

## `GET /api/v1/classes/{classId}/attendance/meetings`

Every meeting of the class, oldest first, both grading periods.

**Returns** `200`

```json
{
  "meetings": [
    {
      "id": 1,
      "date": "2026-12-01",
      "number": 1,
      "period": "final",
      "state": "open",
      "version": 2,
      "counts": {
        "total": 3,
        "present": 3,
        "late": 0,
        "absent": 0,
        "excused": 0,
        "unmarked": 0
      }
    },
    {
      "id": 2,
      "date": "2026-12-03",
      "number": 1,
      "period": "final",
      "state": "open",
      "version": 2,
      "counts": {
        "total": 3,
        "present": 1,
        "late": 1,
        "absent": 1,
        "excused": 0,
        "unmarked": 0
      }
    },
    {
      "id": 3,
      "date": "2026-12-08",
      "number": 1,
      "period": "final",
      "state": "open",
      "version": 2,
      "counts": {
        "total": 3,
        "present": 1,
        "late": 0,
        "absent": 1,
        "excused": 1,
        "unmarked": 0
      }
    },
    {
      "id": 5,
      "date": "2026-12-10",
      "number": 1,
      "period": "final",
      "state": "open",
      "version": 1,
      "counts": {
        "total": 3,
        "present": 0,
        "late": 0,
        "absent": 0,
        "excused": 0,
        "unmarked": 3
      }
    }
  ],
  "term": "final",
  "web": "/classes/classroom/eb1e…?tab=attendance"
}
```

| Field | Meaning |
|---|---|
| `meetings` | The same fields as `meeting` above |
| `term` | The grading period the teacher last worked on, or `null` |
| `web` | The class's attendance page on your website, for what the app doesn't have (points, export). A path that starts with `/`. |

---

## `PUT /api/v1/classes/{classId}/attendance/term`

Remembers the grading period the teacher is working on, so the page opens there next time.

**Body**

```json
{
  "term": "final",
  "actor_id": 12
}
```

**Returns** `200`

```json
{
  "term": "final"
}
```

---

## `POST /api/v1/classes/{classId}/attendance/meetings`

Adds a meeting with all the class's students, unmarked. When there's already a meeting with that
day and number, answer with that one instead of adding another.

**Body**

```json
{
  "date": "2026-12-10",
  "number": 1,
  "period": "final",
  "actor_id": 12
}
```

| Field | Meaning |
|---|---|
| `date` | The day |
| `number` | `1`, or more for another meeting on the same day |
| `period` | `midterm` or `final` |

**Returns** `200`: the meeting and its students.

**Errors:** `422` when that day and number belong to the other grading period.

---

## `GET /api/v1/classes/{classId}/attendance/meetings/{meetingId}`

**Returns** `200`: the meeting and its students.

**Errors:** `404` when it's gone.

---

## `POST /api/v1/classes/{classId}/attendance/meetings/{meetingId}/start`

Puts the students in a meeting that is `not_started`. On other open meetings it changes nothing.

**Body**

```json
{
  "version": 1,
  "actor_id": 12
}
```

**Returns** `200`: the meeting and its students.

**Errors:** `409` for an old version, `422` for a cancelled meeting, `423` for a locked one.

---

## `PUT /api/v1/classes/{classId}/attendance/meetings/{meetingId}/marks`

Saves some students' marks. The app sends a few at a time, a moment after they're tapped, and
keeps them on the phone until you answer.

**Body**

```json
{
  "request_id": "5f0c6a3e-8d1b-4c57-9e2a-7b4f1d9c0a63",
  "version": 1,
  "records": [
    { "student_subject_id": 501, "status": "present", "remarks": null },
    { "student_subject_id": 502, "status": "late", "remarks": "Came at 10:25" },
    { "student_subject_id": 503, "status": "absent", "remarks": null }
  ],
  "actor_id": 12
}
```

| Field | Meaning |
|---|---|
| `request_id` | A UUID made by the app. When the same one comes again, change nothing and answer as before. |
| `records` | Only the students who changed, up to 2,000 |
| `records[].student_subject_id` | The student |
| `records[].status` | The new mark, or `null` to take it away |
| `records[].remarks` | The note, up to 255 characters, or `null` |

**Returns** `200`: the meeting and its students, with the new version.

**Errors**

| Status | When |
|---|---|
| 409 | An old version |
| 423 | The meeting is locked |
| 422 | The meeting is cancelled or not started, or a student isn't in it |
| 403 | `actor_id` is someone else |

---

## `PATCH /api/v1/classes/{classId}/attendance/meetings/{meetingId}/status`

Cancels a meeting, or brings it back. The marks stay, but a cancelled meeting doesn't count.

**Body:** `status` is `cancelled` or `open`.

```json
{
  "status": "cancelled",
  "version": 2,
  "actor_id": 12
}
```

**Returns** `200`: the meeting and its students.

**Errors:** `409` for an old version, `423` for a locked meeting.

---

## `PATCH /api/v1/classes/{classId}/attendance/meetings/{meetingId}/period`

Moves a meeting to the other grading period. The marks stay.

**Body**

```json
{
  "period": "midterm",
  "version": 4,
  "actor_id": 12
}
```

**Returns** `200`: the meeting and its students.

**Errors:** `409` for an old version, `423` for a locked meeting.

---

## `POST /api/v1/classes/{classId}/attendance/meetings/{meetingId}/lock`

Closes a meeting **for good**. Nobody can change it afterwards.

**Body**

```json
{
  "version": 6,
  "actor_id": 12
}
```

**Returns** `200`: the meeting and its students, with `state: "locked"`.

**Errors:** `409` for an old version, `422` when it's cancelled or a student isn't marked yet.

```json
{
  "message": "Mark every student before locking this meeting."
}
```
