# Classwork

[Back to the list of pages](README.md) · [Rules for every request](basics.md)

Assignments and materials of a class, a student's own work, and a teacher checking it. Only for
regular classes, not NSTP ones.

The app shows classwork; a teacher makes assignments and materials on the website.

---

## `GET /api/v1/tasks`

**For** students. All their assignments this semester, from every class, for the Tasks tab. The
app sorts them into missing, due soon and done.

**Returns** `200`: the same fields as an assignment in
[a class's list](#get-apiv1classesclassidclasswork), without `files`. Each has its `class` with
`id`, `subject_code` and `title`.

```json
{
  "items": [
    {
      "kind": "assignment",
      "id": 62,
      "title": "Reading reflection",
      "topic_id": 9,
      "period": "final",
      "category": "Laboratory",
      "points": 10,
      "posted_at": "2026-12-08T11:30:00+08:00",
      "due_at": "2026-12-14T15:59:00+00:00",
      "allow_late": true,
      "published": true,
      "status": "assigned",
      "submitted_at": null,
      "late": false,
      "score": null,
      "has_feedback": false,
      "class": {
        "id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j",
        "subject_code": "IT 201",
        "title": "Data Structures and Algorithms"
      }
    },
    {
      "kind": "assignment",
      "id": 61,
      "title": "Lab 4: Stacks",
      "topic_id": 9,
      "period": "final",
      "category": "Laboratory",
      "points": 20,
      "posted_at": "2026-12-03T11:30:00+08:00",
      "due_at": "2026-12-11T15:59:00+00:00",
      "allow_late": true,
      "published": true,
      "status": "assigned",
      "submitted_at": null,
      "late": false,
      "score": null,
      "has_feedback": false,
      "class": {
        "id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j",
        "subject_code": "IT 201",
        "title": "Data Structures and Algorithms"
      }
    }
  ]
}
```

**Errors:** `404` for a teacher.

---

## `GET /api/v1/classes/{classId}/classwork`

**For** students and teachers. Everything in the class, newest first.

**Returns** `200`, for a student:

```json
{
  "topics": [{ "id": 9, "name": "Stacks and queues" }],
  "items": [
    {
      "kind": "assignment",
      "id": 62,
      "title": "Reading reflection",
      "topic_id": 9,
      "period": "final",
      "category": "Laboratory",
      "points": 10,
      "posted_at": "2026-12-08T11:30:00+08:00",
      "due_at": "2026-12-14T15:59:00+00:00",
      "allow_late": true,
      "published": true,
      "status": "assigned",
      "submitted_at": null,
      "late": false,
      "score": null,
      "has_feedback": false,
      "files": 0
    },
    {
      "kind": "assignment",
      "id": 61,
      "title": "Lab 4: Stacks",
      "topic_id": 9,
      "period": "final",
      "category": "Laboratory",
      "points": 20,
      "posted_at": "2026-12-03T11:30:00+08:00",
      "due_at": "2026-12-11T15:59:00+00:00",
      "allow_late": true,
      "published": true,
      "status": "assigned",
      "submitted_at": null,
      "late": false,
      "score": null,
      "has_feedback": false,
      "files": 1
    },
    {
      "kind": "material",
      "id": 71,
      "title": "Stack slides",
      "topic_id": 9,
      "period": "final",
      "posted_at": "2026-12-01T13:00:00+08:00",
      "published": true,
      "files": 1
    }
  ]
}
```

For a teacher, an assignment has `progress` instead of the student's own status:

```json
{
  "topics": [{ "id": 9, "name": "Stacks and queues" }],
  "items": [
    {
      "kind": "assignment",
      "id": 62,
      "title": "Reading reflection",
      "topic_id": 9,
      "period": "final",
      "category": "Laboratory",
      "points": 10,
      "posted_at": "2026-12-08T11:30:00+08:00",
      "due_at": "2026-12-14T15:59:00+00:00",
      "allow_late": true,
      "published": true,
      "progress": { "students": 3, "turned_in": 0, "to_grade": 0, "graded": 0 },
      "files": 0
    },
    {
      "kind": "assignment",
      "id": 61,
      "title": "Lab 4: Stacks",
      "topic_id": 9,
      "period": "final",
      "category": "Laboratory",
      "points": 20,
      "posted_at": "2026-12-03T11:30:00+08:00",
      "due_at": "2026-12-11T15:59:00+00:00",
      "allow_late": true,
      "published": true,
      "progress": { "students": 3, "turned_in": 2, "to_grade": 2, "graded": 0 },
      "files": 1
    },
    {
      "kind": "material",
      "id": 71,
      "title": "Stack slides",
      "topic_id": 9,
      "period": "final",
      "posted_at": "2026-12-01T13:00:00+08:00",
      "published": true,
      "files": 1
    }
  ]
}
```

| Field | Meaning |
|---|---|
| `topics` | The teacher's topics (`id`, `name`), in their order |
| `items` | The assignments and materials |
| `kind` | `assignment` or `material` |
| `topic_id` | Its topic, or `null` |
| `period` | `midterm`, `final` or `null` |
| `category` | Assignments: the kind of work, such as `Laboratory`, or `null` |
| `points` | Assignments: the highest score |
| `posted_at` | When it was made |
| `due_at` | Assignments: or `null` for no due date |
| `allow_late` | Assignments: work can be turned in after the due date |
| `published` | `false` for a teacher's draft. **Students never get those.** |
| `files` | How many files are attached |
| `status` | For students: `assigned`, `missing`, `turned_in` or `graded`. See below. |
| `submitted_at` | For students: when they turned it in, or `null` |
| `late` | For students: turned in after the due date |
| `score` | For students: or `null` when not graded yet |
| `has_feedback` | For students: the teacher wrote feedback |
| `progress` | For teachers: `students` in the class, how many `turned_in`, are waiting `to_grade`, and are `graded` |

**A student's `status`**, the first one that fits:

| Status | When |
|---|---|
| `graded` | It has a score |
| `turned_in` | Turned in, no score yet |
| `missing` | The due date passed and nothing was turned in |
| `assigned` | Everything else |

---

## `GET /api/v1/classes/{classId}/classwork/{kind}/{itemId}`

**For** students and teachers. One item in full. `{kind}` is `assignments` or `materials`.

**Returns** `200`. A student opening an assignment with questions:

```json
{
  "item": {
    "kind": "assignment",
    "id": 62,
    "title": "Reading reflection",
    "topic_id": 9,
    "period": "final",
    "category": "Laboratory",
    "points": 10,
    "posted_at": "2026-12-08T11:30:00+08:00",
    "due_at": "2026-12-14T15:59:00+00:00",
    "allow_late": true,
    "published": true,
    "status": "assigned",
    "submitted_at": null,
    "late": false,
    "score": null,
    "has_feedback": false,
    "body": "Read chapter 3, then answer the questions.",
    "attachments": [],
    "materials": [],
    "submission": {
      "type": "questions",
      "file_types": "any",
      "extensions": [],
      "allowed_extensions": null,
      "max_files": 5,
      "max_file_mb": 100,
      "link_domain": null,
      "max_links": 5,
      "questions": [
        {
          "id": 15,
          "type": "essay",
          "prompt": "What is a stack used for?",
          "required": true,
          "max_length": null
        },
        {
          "id": 16,
          "type": "short_answer",
          "prompt": "Name one real-world example of a queue.",
          "required": false,
          "max_length": 500
        }
      ]
    }
  },
  "mine": {
    "status": "assigned",
    "submitted_at": null,
    "late": false,
    "score": null,
    "feedback": null,
    "files": [],
    "links": [],
    "answers": [],
    "can_turn_in": true,
    "closed": false
  }
}
```

A material:

```json
{
  "item": {
    "kind": "material",
    "id": 71,
    "title": "Stack slides",
    "topic_id": 9,
    "period": "final",
    "posted_at": "2026-12-01T13:00:00+08:00",
    "published": true,
    "body": "Read pages 4 to 9 before the lab.",
    "attachments": [
      { "id": 201, "name": "stacks.pdf", "size": 482000, "mime_type": "application/pdf" }
    ]
  },
  "mine": null
}
```

| Field | Meaning |
|---|---|
| `item` | The same fields as in the list, without `files`, and these: |
| `item.body` | The instructions or description, as plain text. List items start with `•`. |
| `item.attachments` | Its files, each with `id`, `name`, `size` (bytes) and `mime_type` (or `null`) |
| `item.materials` | Assignments: materials the teacher linked to it (`id`, `title`) |
| `item.submission` | Assignments: [what students hand in](#what-students-hand-in) |
| `mine` | A student's [own work](#a-students-own-work) on an assignment. `null` for teachers and materials. |

**Errors:** `404` when it's gone, or not published for a student.

### What students hand in

| Field of `submission` | Meaning |
|---|---|
| `type` | `files`, `questions` or `links`. Only one kind for each assignment. |
| `file_types` | `any`, `documents`, `images`, `media` or `custom` |
| `extensions` | With `custom`: the ones the teacher typed, such as `["java", "pdf"]` |
| `allowed_extensions` | Every ending that's allowed, or `null` for any file |
| `max_files`, `max_file_mb` | Here, 5 files of up to 100 MB each |
| `link_domain` | Links must be on this site, such as `github.com`, or `null` for any |
| `max_links` | How many links |
| `questions` | With `type: "questions"`: what to answer |
| `questions[].id` | Used again in the answers |
| `questions[].type` | `essay` or `short_answer` |
| `questions[].prompt` | The question |
| `questions[].required` | Must be answered before turning in |
| `questions[].max_length` | For short answers: 500 letters here. `null` for essays. |

### A student's own work

| Field of `mine` | Meaning |
|---|---|
| `status`, `submitted_at`, `late`, `score` | The same as in the list |
| `feedback` | The teacher's words as plain text, or `null` |
| `files` | What they added, with the same fields as `attachments` |
| `links` | The addresses they gave |
| `answers` | Each with `question_id`, `prompt` and `answer`. Unanswered questions are left out. |
| `can_turn_in` | Not turned in yet, and still open |
| `closed` | The due date passed and late work isn't accepted |

---

## `POST /api/v1/classes/{classId}/classwork/assignments/{itemId}/draft`

**For** students. Saves what they have so far, a moment after they stop typing. Nothing is checked
for completeness yet. The teacher can't see a draft.

**Body:** the answers, by question ID:

```json
{
  "answers": { "15": "Undo in a text editor.", "16": "" }
}
```

or the links:

```json
{
  "links": ["https://github.com/example/stack"]
}
```

**Returns** `200`: the whole assignment, the same as
[opening it](#get-apiv1classesclassidclassworkkinditemid). This is the `mine` part:

```json
{
  "mine": {
    "status": "assigned",
    "submitted_at": null,
    "late": false,
    "score": null,
    "feedback": null,
    "files": [],
    "links": [],
    "answers": [
      {
        "question_id": 15,
        "prompt": "What is a stack used for?",
        "answer": "Undo in a text editor."
      }
    ],
    "can_turn_in": true,
    "closed": false
  }
}
```

**Errors:** `422` as `errors.assignment` when it's closed. When the work is already turned in,
change nothing and still answer `200`.

---

## `POST /api/v1/classes/{classId}/classwork/assignments/{itemId}/files`

**For** students. Adds one file to their work before it's turned in.

**Body:** a file upload (`multipart/form-data`) with the file in the field `file`.

**Returns** `200`: the whole assignment. This is the `mine` part:

```json
{
  "mine": {
    "status": "assigned",
    "submitted_at": null,
    "late": false,
    "score": null,
    "feedback": null,
    "files": [{ "id": 205, "name": "MyStack.java", "size": 4120, "mime_type": "text/plain" }],
    "links": [],
    "answers": [],
    "can_turn_in": true,
    "closed": false
  }
}
```

**Errors**

| Status | `code` | When |
|---|---|---|
| 422 | | As `errors.file`: too big, a kind that isn't allowed, or too many files |
| 422 | | As `errors.assignment`: it's closed |
| 409 | | It's already turned in |
| 503 | `DRIVE_UNAVAILABLE` | The place where files are kept doesn't answer. Here that's Google Drive. |

```json
{
  "message": "Allowed file types: java, pdf.",
  "errors": { "file": ["Allowed file types: java, pdf."] }
}
```

---

## `DELETE /api/v1/classes/{classId}/classwork/assignments/{itemId}/files/{fileId}`

**For** students. Takes one of their files off before the work is turned in.

**Returns** `200`: the whole assignment.

**Errors:** `404` when the file is gone, `409` when the work is already turned in.

---

## `POST /api/v1/classes/{classId}/classwork/assignments/{itemId}/turn-in`

**For** students. Hands the work in. **It's final:** they can't change it afterwards.

**Body:** the same as a draft: `answers` or `links`, or an empty `answers` for work with files.
What's sent here counts over what was saved in the draft.

Check that the work is complete: at least one file, at least one link, or every required question
answered (and at least one answer). When it's already turned in, answer `200` and change nothing.

**Returns** `200`: the whole assignment. This is the `mine` part:

```json
{
  "mine": {
    "status": "turned_in",
    "submitted_at": "2026-12-10T02:20:00+00:00",
    "late": false,
    "score": null,
    "feedback": null,
    "files": [{ "id": 205, "name": "MyStack.java", "size": 4120, "mime_type": "text/plain" }],
    "links": [],
    "answers": [],
    "can_turn_in": false,
    "closed": false
  }
}
```

**Errors:** `422` as `errors.answers`, `errors.links`, `errors.file` or `errors.assignment`.

```json
{
  "message": "Answer question 1.",
  "errors": { "answers": ["Answer question 1."] }
}
```

```json
{
  "message": "Links must be on github.com.",
  "errors": { "links": ["Links must be on github.com."] }
}
```

---

## `GET /api/v1/classes/{classId}/files/{fileId}/link`

**For** anyone who may open the file: a file of a post, an assignment, a material, or a student's
work (their own, or turned in to this teacher).

Downloads can't send the token, so the app first asks for a link that works by itself for a short
time.

**Returns** `200`

```json
{
  "path": "/api/v1/files/201?class=31&expires=1796869500&preview=1&user=101&signature=8c1f…",
  "expires_at": "2026-12-10T10:25:00+08:00"
}
```

| Field | Meaning |
|---|---|
| `path` | Where the file is, **starting with `/api/`**. The app puts your address in front of it. |
| `expires_at` | When the link stops working. Here, after 5 minutes. |

Put something in the link that can't be guessed or changed. This SIS signs it (`signature`) and
checks again, when it's opened, that the person may see the file.

**Errors:** `404` when the file is gone or isn't theirs.

---

## `GET /api/v1/files/{fileId}`

**For** whoever has the link from the request above. No token is sent.

**Returns** `200` with the file itself, not JSON. Send its real `Content-Type`, and its name in
`Content-Disposition`.

This address is only what this SIS uses. Yours can be any path that starts with `/api/`.

**Errors:** `403` when the link is too old, `404` when the file is gone, `503` when the place
where files are kept doesn't answer. The app has its own words for these three.

---

## `GET /api/v1/classes/{classId}/classwork/assignments/{itemId}/student-work`

**For** the class's teacher. Every student in the class and where their work stands, by last name.

**Returns** `200`

```json
{
  "assignment": {
    "id": 61,
    "title": "Lab 4: Stacks",
    "points": 20,
    "due_at": "2026-12-11T15:59:00+00:00"
  },
  "students": [
    {
      "student_subject_id": 501,
      "id_number": "2025-00101",
      "first_name": "Juan",
      "last_name": "Dela Cruz",
      "status": "to_grade",
      "submission_id": 3,
      "submitted_at": "2026-12-10T02:20:00+00:00",
      "late": false,
      "score": null
    },
    {
      "student_subject_id": 503,
      "id_number": "2025-00103",
      "first_name": "Carlo",
      "last_name": "Diaz",
      "status": "not_turned_in",
      "submission_id": null,
      "submitted_at": null,
      "late": false,
      "score": null
    },
    {
      "student_subject_id": 502,
      "id_number": "2025-00102",
      "first_name": "Ana",
      "last_name": "Reyes",
      "status": "to_grade",
      "submission_id": 1,
      "submitted_at": "2026-12-09T11:20:00+00:00",
      "late": false,
      "score": null
    }
  ]
}
```

| Field | Meaning |
|---|---|
| `assignment` | Its `id`, `title`, `points` and `due_at` |
| `student_subject_id` | [The student in this class](basics.md#ids) |
| `id_number`, `first_name`, `last_name` | Can be `null` |
| `status` | `not_turned_in`, `to_grade` or `graded` |
| `submission_id` | For the next two requests. `null` until it's turned in: **a draft stays the student's own.** |
| `submitted_at` | Or `null` |
| `late` | Turned in after the due date |
| `score` | Or `null` |

**Errors:** `404` for a student who asks, or when the assignment is gone.

---

## `GET /api/v1/classes/{classId}/classwork/assignments/{itemId}/student-work/{submissionId}`

**For** the class's teacher. What one student turned in.

**Returns** `200`

```json
{
  "student": {
    "student_subject_id": 501,
    "id_number": "2025-00101",
    "first_name": "Juan",
    "last_name": "Dela Cruz",
    "status": "to_grade",
    "submission_id": 3,
    "submitted_at": "2026-12-10T02:20:00+00:00",
    "late": false,
    "score": null
  },
  "points": 20,
  "feedback": null,
  "files": [{ "id": 205, "name": "MyStack.java", "size": 4120, "mime_type": "text/plain" }],
  "links": [],
  "answers": []
}
```

| Field | Meaning |
|---|---|
| `student` | The same fields as in the list above |
| `points` | The highest score |
| `feedback` | Plain text, or `null` |
| `files` | Each with `id`, `name`, `size` and `mime_type` |
| `links` | The addresses they gave |
| `answers` | Every question, each with `question_id`, `prompt`, `answer` (`null` when left blank) and `removed` (the teacher took the question out later) |

**Errors:** `404` when it's gone.

---

## `PUT /api/v1/classes/{classId}/classwork/assignments/{itemId}/student-work/{submissionId}`

**For** the class's teacher. Saves the score and the feedback. The student sees them right away, and
gets an alert about new or changed feedback.

**Body**

```json
{
  "score": 18,
  "feedback": "Good work. Handle popping an empty stack too.",
  "before": { "score": null, "feedback": null }
}
```

| Field | Required | Meaning |
|---|---|---|
| `score` | Yes | A whole number from 0 to `points`, or `null` to take the score away |
| `feedback` | Yes | Plain text up to 10,000 characters, or `null` |
| `before` | No | The score and feedback that were on the screen |

`before` keeps two people, or a phone and the website, from writing over each other. When what's
saved now is neither `before` nor what's being sent, save nothing and answer `409`.

**Returns** `200`: the same as opening the work, with the new score.

```json
{
  "student": {
    "student_subject_id": 501,
    "id_number": "2025-00101",
    "first_name": "Juan",
    "last_name": "Dela Cruz",
    "status": "graded",
    "submission_id": 3,
    "submitted_at": "2026-12-10T02:20:00+00:00",
    "late": false,
    "score": 18
  },
  "points": 20,
  "feedback": "Good work. Handle popping an empty stack too.",
  "files": [{ "id": 205, "name": "MyStack.java", "size": 4120, "mime_type": "text/plain" }],
  "links": [],
  "answers": []
}
```

**Errors**

| Status | `code` | When |
|---|---|---|
| 409 | `WORK_CHANGED` | It was graded somewhere else. The app gets the new score, shows both, and lets the teacher choose. |
| 422 | | As `errors.score` or `errors.feedback` |
| 404 | | The work is gone |

```json
{
  "code": "WORK_CHANGED",
  "message": "This was graded somewhere else after you opened it. The score there is 18 of 20."
}
```
