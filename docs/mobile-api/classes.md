# Classes

[Back to the list of pages](README.md) · [Rules for every request](basics.md)

A class is one subject for one section with one teacher, this semester. A student sees the classes
they take, a teacher the ones they teach.

Leave out dropped subjects, other semesters, and classes that aren't theirs. **Every request for
one class must check that it's on the person's list.** If it isn't, answer `404`:

```json
{
  "message": "This class isn't on your list this semester."
}
```

---

## `GET /api/v1/classes`

**For** students and teachers. This one answer fills the Classes tab, the timetable, today's
schedule and the pictures people save.

**Returns** `200`, for a student:

```json
{
  "term": { "semester": "First", "start_year": 2026, "end_year": 2027 },
  "section": "BSIT-2A",
  "classes": [
    {
      "id": "cls_01m1qz7k8w5h3r1v7k0m2n6c9x",
      "kind": "class",
      "subject_code": "GE 5",
      "title": "Science, Technology and Society",
      "section": "BSIT-2A",
      "teacher": "Jose P. Garcia",
      "meetings": [
        { "days": ["Friday"], "start_time": "08:00", "end_time": "11:00", "room": "Room 101" }
      ],
      "student_count": null,
      "new_announcements": 0
    },
    {
      "id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j",
      "kind": "class",
      "subject_code": "IT 201",
      "title": "Data Structures and Algorithms",
      "section": "BSIT-2A",
      "teacher": "Maria E. Santos",
      "meetings": [
        {
          "days": ["Tuesday", "Thursday"],
          "start_time": "10:00",
          "end_time": "11:30",
          "room": "Lab 1"
        }
      ],
      "student_count": null,
      "new_announcements": 1
    },
    {
      "id": "cls_01m1qz7k5d2p7y6f1s9g3b8a4e",
      "kind": "class",
      "subject_code": "IT 202",
      "title": "Web Systems and Technologies",
      "section": "BSIT-2A",
      "teacher": "Maria E. Santos",
      "meetings": [
        {
          "days": ["Monday", "Wednesday"],
          "start_time": "13:00",
          "end_time": "14:30",
          "room": "Room 204"
        }
      ],
      "student_count": null,
      "new_announcements": 0
    },
    {
      "id": "nstp_01m1qz8a4s7d0f3g6h9j2k5l8z",
      "kind": "nstp",
      "subject_code": "NSTP",
      "title": "NSTP – CWTS",
      "section": "CWTS-A",
      "teacher": "Maria E. Santos",
      "meetings": [
        {
          "days": ["Saturday"],
          "start_time": "08:00",
          "end_time": "11:00",
          "room": "Room 101"
        }
      ],
      "student_count": null,
      "new_announcements": 0
    }
  ]
}
```

and for a teacher:

```json
{
  "term": { "semester": "First", "start_year": 2026, "end_year": 2027 },
  "section": null,
  "classes": [
    {
      "id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j",
      "kind": "class",
      "subject_code": "IT 201",
      "title": "Data Structures and Algorithms",
      "section": "BSIT-2A",
      "teacher": "Maria E. Santos",
      "meetings": [
        {
          "days": ["Tuesday", "Thursday"],
          "start_time": "10:00",
          "end_time": "11:30",
          "room": "Lab 1"
        }
      ],
      "student_count": 3,
      "new_announcements": null
    },
    {
      "id": "cls_01m1qz7k5d2p7y6f1s9g3b8a4e",
      "kind": "class",
      "subject_code": "IT 202",
      "title": "Web Systems and Technologies",
      "section": "BSIT-2A",
      "teacher": "Maria E. Santos",
      "meetings": [
        {
          "days": ["Monday", "Wednesday"],
          "start_time": "13:00",
          "end_time": "14:30",
          "room": "Room 204"
        }
      ],
      "student_count": 3,
      "new_announcements": null
    },
    {
      "id": "nstp_01m1qz8a4s7d0f3g6h9j2k5l8z",
      "kind": "nstp",
      "subject_code": "NSTP",
      "title": "NSTP – CWTS",
      "section": "CWTS-A",
      "teacher": "Maria E. Santos",
      "meetings": [
        {
          "days": ["Saturday"],
          "start_time": "08:00",
          "end_time": "11:00",
          "room": "Room 101"
        }
      ],
      "student_count": 2,
      "new_announcements": null
    }
  ]
}
```

| Field | Meaning |
|---|---|
| `term` | The semester now, or `null` when none is open |
| `term.semester` | `First`, `Second` and `Summer` show as "1st Semester", "2nd Semester" and "Summer". Another word shows as it is, plus "Semester". |
| `term.start_year`, `term.end_year` | The school year |
| `section` | A student's own section. `null` for teachers, and for students who aren't enrolled. |
| `classes` | In any order; the app sorts them by day and time |
| `id` | The [class ID](basics.md#ids) |
| `kind` | `class`, or `nstp` for an NSTP class |
| `subject_code`, `title` | Such as `IT 201` and `Data Structures and Algorithms` |
| `section` (of a class) | The class's section |
| `teacher` | The teacher's name, or `null` |
| `meetings` | When it meets. One entry for each time and room. |
| `meetings[].days` | Full English names: `Monday` to `Sunday`. An empty list when not decided yet (TBA). |
| `meetings[].start_time`, `meetings[].end_time` | `HH:MM`, or `null` when TBA |
| `meetings[].room` | Or `null` |
| `student_count` | For teachers: how many students. `null` for students. |
| `new_announcements` | For students: posts they haven't seen. `null` for teachers. |

**NSTP classes** (`kind: "nstp"`) have a schedule, and for their teacher a list of students and the
grades. There are no posts, classwork or attendance: the app doesn't ask, and the answer is `404`.

**Errors:** `503` with the code `CLASSES_UNAVAILABLE` when classes can't be listed at all yet.

---

## `GET /api/v1/classes/{classId}`

**For** students and teachers. One class, for the top of its page.

**Returns** `200`: a `class` with the same fields as in the list.

```json
{
  "class": {
    "id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j",
    "kind": "class",
    "subject_code": "IT 201",
    "title": "Data Structures and Algorithms",
    "section": "BSIT-2A",
    "teacher": "Maria E. Santos",
    "meetings": [
      {
        "days": ["Tuesday", "Thursday"],
        "start_time": "10:00",
        "end_time": "11:30",
        "room": "Lab 1"
      }
    ],
    "student_count": null,
    "new_announcements": 1
  }
}
```

---

## `GET /api/v1/classes/{classId}/students`

**For** the class's teacher. The students in the class, by last name, without the dropped ones.
NSTP classes have one too.

**Returns** `200`

```json
{
  "students": [
    {
      "id": "101",
      "id_number": "2025-00101",
      "name": "Juan D. Dela Cruz",
      "first_name": "Juan",
      "middle_name": "D.",
      "last_name": "Dela Cruz"
    },
    {
      "id": "103",
      "id_number": "2025-00103",
      "name": "Carlo B. Diaz",
      "first_name": "Carlo",
      "middle_name": "B.",
      "last_name": "Diaz"
    },
    {
      "id": "102",
      "id_number": "2025-00102",
      "name": "Ana M. Reyes",
      "first_name": "Ana",
      "middle_name": "M.",
      "last_name": "Reyes"
    }
  ]
}
```

| Field | Meaning |
|---|---|
| `id` | The student's own number, as text |
| `id_number` | The school ID number |
| `name` | The whole name |
| `first_name`, `middle_name`, `last_name` | The same in parts, for "Dela Cruz, Juan D.". Any can be `null`. |

**Errors:** `404` for a student who asks.
