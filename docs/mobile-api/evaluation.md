# Evaluation

[Back to the list of pages](README.md) · [Rules for every request](basics.md)

While the school's faculty evaluation is open, students rate the instructor of each of their
classes. In this SIS, a class's [grades](grades.md) stay hidden until the student has done that.

All of these are only for students; a teacher gets `403`. If your school has no evaluation, only
the first one is needed, and it always answers with nothing.

Answers are anonymous for the instructor. Keep who wrote what to yourself.

---

## `GET /api/v1/evaluation`

The evaluation that's open now, and the student's classes in it.

**Returns** `200`

```json
{
  "evaluation": {
    "semester": "First",
    "start_year": 2026,
    "end_year": 2027,
    "end_date": "2026-12-18",
    "questions": 3
  },
  "classes": [
    {
      "id": 501,
      "instructor": "Maria E. Santos",
      "subject_code": "IT 201",
      "title": "Data Structures and Algorithms",
      "submitted": true,
      "answered": 3
    },
    {
      "id": 511,
      "instructor": "Maria E. Santos",
      "subject_code": "IT 202",
      "title": "Web Systems and Technologies",
      "submitted": true,
      "answered": 3
    },
    {
      "id": 521,
      "instructor": "Jose P. Garcia",
      "subject_code": "GE 5",
      "title": "Science, Technology and Society",
      "submitted": false,
      "answered": 0
    }
  ]
}
```

| Field | Meaning |
|---|---|
| `evaluation` | `null` when none is open; `classes` is then empty |
| `evaluation.semester`, `start_year`, `end_year` | The semester it's about |
| `evaluation.end_date` | The last day, as `YYYY-MM-DD` |
| `evaluation.questions` | How many questions there are |
| `classes[].id` | The student's place in the class, used in the requests below |
| `classes[].instructor` | Who they rate |
| `classes[].subject_code`, `classes[].title` | The class |
| `classes[].submitted` | Done |
| `classes[].answered` | How many questions are answered so far |

---

## `GET /api/v1/evaluation/{studentSubjectId}`

One class's questions, with what the student filled in so far, or what they submitted.

**Returns** `200`

```json
{
  "id": 521,
  "instructor": "Jose P. Garcia",
  "subject_code": "GE 5",
  "title": "Science, Technology and Society",
  "submitted": false,
  "min_words": 10,
  "criteria": [
    {
      "id": 1,
      "title": "Teaching",
      "questions": [
        { "id": 81, "text": "Explains the lessons clearly." },
        { "id": 82, "text": "Answers questions well." }
      ]
    },
    {
      "id": 2,
      "title": "Classroom management",
      "questions": [{ "id": 83, "text": "Starts and ends the class on time." }]
    }
  ],
  "answers": { "81": 5, "82": 4 },
  "strengths": "Gives examples",
  "weaknesses": ""
}
```

| Field | Meaning |
|---|---|
| `id`, `instructor`, `subject_code`, `title`, `submitted` | The same as in the list |
| `min_words` | The fewest words in each comment |
| `criteria` | The questions in groups, in order. Each has an `id`, a `title` and its `questions` (`id`, `text`). |
| `answers` | Ratings from 1 to 5, by question ID. An empty object, `{}`, when there are none. |
| `strengths`, `weaknesses` | The two comments. Empty text, `""`, when there's none. |

**Errors:** `404` when this class isn't in an open evaluation.

---

## `PUT /api/v1/evaluation/{studentSubjectId}/draft`

Saves what's filled in so far, a moment after each change. Nothing has to be complete.

**Body**

```json
{
  "answers": { "81": 5, "82": 4 },
  "strengths": "Gives examples",
  "weaknesses": ""
}
```

**Returns** `200`. The app only looks at the status, not at `saved`.

```json
{
  "saved": true
}
```

**Errors:** `409` with the code `ALREADY_SUBMITTED`, or `404` when it isn't open.

---

## `POST /api/v1/evaluation/{studentSubjectId}/submit`

**It's final:** the student can't change it afterwards. Every question and both comments are
needed.

**Body**

```json
{
  "answers": { "81": 5, "82": 4, "83": 4 },
  "strengths": "Gives real examples and is always ready for our questions in class.",
  "weaknesses": "Sometimes a little fast near the end of the hour for us."
}
```

**Returns** `200`: the same as opening it, now with `submitted: true`.

**Errors**

| Status | `code` | When |
|---|---|---|
| 422 | | Something is missing, as `errors.answers`, `errors.strengths` or `errors.weaknesses` |
| 409 | `ALREADY_SUBMITTED` | It was submitted before. The app treats it as done. |
| 404 | | The evaluation isn't open anymore |

```json
{
  "message": "Answer every question before you submit. (and 2 more errors)",
  "errors": {
    "answers": ["Answer every question before you submit."],
    "strengths": ["Write at least 10 words."],
    "weaknesses": ["Write at least 10 words."]
  }
}
```
