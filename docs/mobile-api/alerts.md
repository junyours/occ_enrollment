# Alerts

[Back to the list of pages](README.md) · [Rules for every request](basics.md)

The notifications in the Alerts tab, for students and teachers. They only show inside the app: it
doesn't send notifications to the phone's lock screen yet.

---

## `GET /api/v1/notifications`

Newest first, 20 at a time.

| Address part | Meaning |
|---|---|
| `?cursor=…` | The last answer's `next_cursor`, for older ones |

**Returns** `200`

```json
{
  "items": [
    {
      "id": "a802ac12-50a1-4824-8164-2346a36baac3",
      "type": "announcement.posted",
      "category": "classes",
      "title": "New announcement · IT 202",
      "body": "Bring your laptops tomorrow.",
      "actor": "Maria E. Santos",
      "by_teacher": true,
      "comment": null,
      "link": {
        "screen": "class.announcements",
        "params": { "class_id": "cls_01m1qz7k5d2p7y6f1s9g3b8a4e", "announcement_id": 3 }
      },
      "read": false,
      "created_at": "2026-12-10T10:20:00+08:00"
    },
    {
      "id": "57014a16-2f35-4f42-9cba-6d0687dd7cc7",
      "type": "announcement.posted",
      "category": "classes",
      "title": "New announcement · IT 201",
      "body": "Bring your laptops tomorrow.",
      "actor": "Maria E. Santos",
      "by_teacher": true,
      "comment": null,
      "link": {
        "screen": "class.announcements",
        "params": { "class_id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j", "announcement_id": 2 }
      },
      "read": false,
      "created_at": "2026-12-10T10:20:00+08:00"
    },
    {
      "id": "e07d063c-34a4-4849-ab3a-a4b18b75e1cf",
      "type": "announcement.replied",
      "category": "classes",
      "title": "New reply · IT 201",
      "body": "Maria E. Santos: No, closed notes.",
      "actor": "Maria E. Santos",
      "by_teacher": true,
      "comment": { "post_id": 1, "class": "IT 201", "text": "No, closed notes." },
      "link": {
        "screen": "class.announcements",
        "params": { "class_id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j", "announcement_id": 1 }
      },
      "read": false,
      "created_at": "2026-12-08T16:40:00+08:00"
    },
    {
      "id": "51fe071b-77e0-4660-9856-4872c02d3eb8",
      "type": "announcement.posted",
      "category": "classes",
      "title": "New announcement · IT 201",
      "body": "Quiz 3 is on Friday. Read chapters 3 and 4.",
      "actor": "Maria E. Santos",
      "by_teacher": true,
      "comment": null,
      "link": {
        "screen": "class.announcements",
        "params": { "class_id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j", "announcement_id": 1 }
      },
      "read": false,
      "created_at": "2026-12-08T15:00:00+08:00"
    }
  ],
  "next_cursor": null
}
```

| Field | Meaning |
|---|---|
| `items` | The alerts |
| `id` | Text, different for each alert |
| `type` | [What happened](#types) |
| `category` | `classes`, `grades`, `enrollment`, `requests`, `account` or `system` |
| `title`, `body` | What the app shows |
| `actor` | Who did it, or `null` |
| `by_teacher` | That was the class's teacher, not a classmate |
| `comment` | For a comment or a reply: the `post_id`, the `class` (its subject code) and the `text`. Otherwise `null`. The app puts comments on the same post in one row. |
| `link` | [What tapping it opens](#links), or `null` |
| `read` | They have seen it |
| `created_at` | When |
| `next_cursor` | For the next part, or `null` at the end |

### Types

| `type` | Who gets it | When |
|---|---|---|
| `announcement.posted` | Students in the class | A teacher posted |
| `announcement.commented` | The teacher | A student commented on their post |
| `announcement.replied` | The person it answers, and who started the thread | Someone replied |
| `classwork.feedback` | The student | A teacher wrote or changed feedback on their work |
| `attendance.absence_notice` | The student | A teacher sent [a notice](dashboard.md) |
| `grades.released` | The student | The registrar released a grade. Don't put the grade in it. |
| `grades.upload_closing` | The teacher | The time to enter grades is almost over |
| `grades.more_time` | The teacher | The registrar gave them more time to submit grades |

A type the app doesn't know still shows, with a plain bell. So you can add your own.

### Links

| `screen` | `params` | Opens |
|---|---|---|
| `class.announcements` | `class_id`, `announcement_id` | The post |
| `class.assignment` | `class_id`, `assignment_id` | The assignment |
| `class.attendance` | `class_id` | The class's Attendance tab |
| `classes` | | The Classes tab |
| `enrollment.record` | | The student's Grades |

`class_id` is the [class ID](basics.md#ids). Send `link: null` when the class isn't on the person's
list anymore, such as one from last semester. Extra `params` are fine.

---

## `GET /api/v1/notifications/counts`

How many are unread, for the number on the tab. The app asks every minute while it's open, so make
it quick.

**Returns** `200`

```json
{
  "unread": 2,
  "by_category": { "classes": 2 }
}
```

| Field | Meaning |
|---|---|
| `unread` | All of them |
| `by_category` | The same number in parts. The app doesn't use it yet; `{}` is fine. |

---

## `POST /api/v1/notifications/read`

Marks some as read. The app sends all the alerts behind one row.

**Body:** up to 500 alert IDs, as `ids`.

```json
{
  "ids": ["a802ac12-50a1-4824-8164-2346a36baac3"]
}
```

**Returns** `200`. `updated` is how many were unread until now.

```json
{
  "updated": 1
}
```

---

## `POST /api/v1/notifications/read-all`

Marks all as read. The app sends no body. This SIS's website can send a `category`, to mark only
that one.

**Returns** `200`, with `updated` as above.

```json
{
  "updated": 1
}
```
