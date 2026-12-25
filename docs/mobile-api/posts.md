# Posts

[Back to the list of pages](README.md) · [Rules for every request](basics.md)

A teacher's announcements in a class, with comments from the class. Only for regular classes, not
NSTP ones.

**Seen or not.** The app shows a dot on new posts, and shows the teacher how many students have
seen a post. In this SIS both come from [alerts](alerts.md): a post sends an alert to every
student in the class, and the post is "seen" once that alert is read.

---

## `GET /api/v1/posts/latest`

**For** students. The 3 newest posts of all their classes together, for Home.

**Returns** `200`

```json
{
  "items": [
    {
      "id": 3,
      "excerpt": "Bring your laptops tomorrow.",
      "author": "Maria E. Santos",
      "posted_at": "2026-12-10T02:20:00+00:00",
      "files": 0,
      "new": true,
      "class": {
        "id": "cls_01m1qz7k5d2p7y6f1s9g3b8a4e",
        "subject_code": "IT 202",
        "title": "Web Systems and Technologies"
      }
    },
    {
      "id": 2,
      "excerpt": "Bring your laptops on Friday.",
      "author": "Maria E. Santos",
      "posted_at": "2026-12-10T02:20:00+00:00",
      "files": 0,
      "new": true,
      "class": {
        "id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j",
        "subject_code": "IT 201",
        "title": "Data Structures and Algorithms"
      }
    },
    {
      "id": 1,
      "excerpt": "Quiz 3 is on Friday. Read chapters 3 and 4.",
      "author": "Maria E. Santos",
      "posted_at": "2026-12-08T07:00:00+00:00",
      "files": 0,
      "new": true,
      "class": {
        "id": "cls_01m1qz7k3v8n4x2c9t5r6w0h1j",
        "subject_code": "IT 201",
        "title": "Data Structures and Algorithms"
      }
    }
  ]
}
```

| Field | Meaning |
|---|---|
| `items` | The posts |
| `id` | The post's number |
| `excerpt` | The start of the text on one line (160 letters here). Empty for a post with only files. |
| `author` | Who posted it, or `null` |
| `posted_at` | When |
| `files` | How many files it has |
| `new` | This student hasn't seen it |
| `class` | The class it's in: `id`, `subject_code` and `title` |

**Errors:** `404` for a teacher.

---

## `GET /api/v1/classes/{classId}/posts`

**For** students and teachers. Newest first, 20 at a time. Pinned posts come first.

| Address part | Meaning |
|---|---|
| `?before=…` | The last answer's `next_cursor`, for older posts |

**Returns** `200`, for a teacher:

```json
{
  "items": [
    {
      "id": 2,
      "text": "Bring your laptops on Friday.",
      "html": "<p>Bring your laptops <strong>on Friday</strong>.</p>",
      "author": "Maria E. Santos",
      "posted_at": "2026-12-10T02:20:00+00:00",
      "published": true,
      "scheduled_at": null,
      "edited": true,
      "pinned": false,
      "comments_enabled": false,
      "comments_count": 0,
      "files": [],
      "seen": { "seen": 1, "total": 3 },
      "new": false
    },
    {
      "id": 1,
      "text": "Quiz 3 is on Friday. Read chapters 3 and 4.",
      "html": "<p>Quiz 3 is on Friday. Read <strong>chapters 3 and 4</strong>.</p>",
      "author": "Maria E. Santos",
      "posted_at": "2026-12-08T07:00:00+00:00",
      "published": true,
      "scheduled_at": null,
      "edited": false,
      "pinned": false,
      "comments_enabled": true,
      "comments_count": 2,
      "files": [],
      "seen": { "seen": 1, "total": 3 },
      "new": false
    }
  ],
  "next_cursor": null
}
```

| Field | Meaning |
|---|---|
| `text` | Plain text. Paragraphs and list items are on their own lines. |
| `html` | The same with bold text, lists and links. See [what may be in it](#text-with-formatting). |
| `author` | Or `null` |
| `posted_at` | `null` when it isn't posted yet |
| `published` | `false` for a teacher's draft or scheduled post. **Students never get those.** |
| `scheduled_at` | When it will be posted by itself, or `null` |
| `edited` | Its text was changed after it was posted |
| `pinned` | The teacher keeps it at the top |
| `comments_enabled` | `false`: only the teacher can comment |
| `comments_count` | With replies |
| `files` | Each with `id`, `name` and `size` (in bytes). Open one with [a link](classwork.md#get-apiv1classesclassidfilesfileidlink). |
| `seen` | For the teacher: how many students have `seen` it, of the `total` it was sent to. `null` for students. |
| `new` | For students: not seen yet. Always `false` for the teacher. |
| `next_cursor` | For the next part, or `null` at the end |

---

## `GET /api/v1/classes/{classId}/posts/{postId}`

**For** students and teachers. One post with its comments.

**Returns** `200`, for the teacher:

```json
{
  "post": {
    "id": 1,
    "text": "Quiz 3 is on Friday. Read chapters 3 and 4.",
    "html": "<p>Quiz 3 is on Friday. Read <strong>chapters 3 and 4</strong>.</p>",
    "author": "Maria E. Santos",
    "posted_at": "2026-12-08T07:00:00+00:00",
    "published": true,
    "scheduled_at": null,
    "edited": false,
    "pinned": false,
    "comments_enabled": true,
    "comments_count": 2,
    "files": [],
    "seen": { "seen": 1, "total": 3 },
    "new": false
  },
  "comments": [
    {
      "id": 1,
      "text": "Is it open notes?",
      "author": "Juan D. Dela Cruz",
      "by_teacher": false,
      "mine": false,
      "can_delete": true,
      "created_at": "2026-12-08T16:12:00+08:00",
      "reply_to": null,
      "replies": [
        {
          "id": 2,
          "text": "No, closed notes.",
          "author": "Maria E. Santos",
          "by_teacher": true,
          "mine": true,
          "can_delete": true,
          "created_at": "2026-12-08T16:40:00+08:00",
          "reply_to": "Juan D. Dela Cruz",
          "replies": []
        }
      ]
    }
  ],
  "can_comment": true,
  "seen_by": {
    "seen": [{ "first_name": "Juan", "middle_name": "D.", "last_name": "Dela Cruz" }],
    "not_seen": [
      { "first_name": "Carlo", "middle_name": "B.", "last_name": "Diaz" },
      { "first_name": "Ana", "middle_name": "M.", "last_name": "Reyes" }
    ]
  },
  "unread_alerts": true
}
```

| Field | Meaning |
|---|---|
| `post` | The same fields as in the list |
| `comments` | Oldest first, each with its `replies` |
| `comments[].text` | Plain text |
| `comments[].author` | The name, or `null` |
| `comments[].by_teacher` | Written by the class's teacher |
| `comments[].mine` | Written by the person asking |
| `comments[].can_delete` | Their own comment; for the teacher, every comment |
| `comments[].created_at` | When |
| `comments[].reply_to` | The person a reply answers, shown as "@Name", or `null` |
| `comments[].replies` | The same fields again. Replies go 2 levels deep. |
| `can_comment` | They may comment on this post now |
| `seen_by` | For the teacher: the students who have `seen` it and who have `not_seen` it, by last name. Each has a `first_name`, `middle_name` and `last_name`. `null` for students. |
| `unread_alerts` | They have unread alerts about this post, a comment or a reply. The app then calls [read](#post-apiv1classesclassidpostspostidread). |

**Errors:** `404` when it was deleted, or when a student asks for one that isn't posted yet.

---

## `POST /api/v1/classes/{classId}/posts/{postId}/read`

**For** students and teachers. They opened this post: mark every alert about it, its comments and
replies as read. No body.

**Returns** `200`. `updated` is how many were marked.

```json
{
  "updated": 2
}
```

---

## `POST /api/v1/classes/{classId}/posts/read`

**For** students. They opened the class's list of posts: mark all its posts as seen. No body.

**Returns** `200`, with `updated` as above.

```json
{
  "updated": 1
}
```

---

## `POST /api/v1/classes/{classId}/posts`

**For** the class's teacher. Posts right away, and sends every student an alert.

**Body**

```json
{
  "body": "<p>Bring your laptops <strong>tomorrow</strong>.</p>",
  "comments_enabled": true,
  "also_class_ids": ["cls_01m1qz7k5d2p7y6f1s9g3b8a4e"],
  "request_id": "5576aa5c-526f-432f-b818-0ebc17491d4d"
}
```

| Field | Required | Meaning |
|---|---|---|
| `body` | Yes | [Text with formatting](#text-with-formatting), up to 20,000 characters |
| `comments_enabled` | No | `true` when left out |
| `also_class_ids` | No | Up to 30 of the teacher's other classes. Each gets its own copy. |
| `request_id` | Yes | A random text, up to 64 characters, made by the app for this one post |

When the same `request_id` comes again, don't post it twice: answer the same as the first time.
This SIS remembers it for a day.

**Returns** `201`: the post in this class, and how many classes got it.

```json
{
  "id": 2,
  "classes": 2
}
```

**Errors**

| Status | `code` | When |
|---|---|---|
| 422 | | As `errors.body` when there's nothing to read, or as `errors.also_class_ids` when a class isn't theirs |
| 403 | | A student tries |
| 409 | `POST_IN_PROGRESS` | The first copy is still being saved |

---

## `PATCH /api/v1/classes/{classId}/posts/{postId}`

**For** the class's teacher. Changes the text, or turns comments on or off.

**Body:** one of these, or both.

```json
{
  "body": "<p>Bring your laptops <strong>on Friday</strong>.</p>"
}
```

```json
{
  "comments_enabled": false
}
```

Changing the text marks the post as edited. Comments that are already there stay.

**Returns** `200`

```json
{
  "id": 2
}
```

**Errors:** `422` as `errors.body`, `404` when the post is gone, `403` for a student.

---

## `DELETE /api/v1/classes/{classId}/posts/{postId}`

**For** the class's teacher. Deletes the post with its comments, files and alerts. Copies in other
classes stay.

**Returns** `200`. The app only looks at the status, not at `deleted`.

```json
{
  "deleted": true
}
```

**Errors:** `404` when it's already gone. The app then takes it off the screen too.

---

## `POST /api/v1/classes/{classId}/posts/{postId}/comments`

**For** students and teachers. Students only while `comments_enabled` is on.

**Body**

```json
{
  "body": "No, closed notes.",
  "parent_id": 1,
  "mention": true
}
```

| Field | Required | Meaning |
|---|---|---|
| `body` | Yes | Plain text, up to 1,000 characters |
| `parent_id` | No | The comment this answers. `null` for a new comment. |
| `mention` | No | `true`: show "@Name" of the person it answers before the reply |

Send an alert to the teacher for a student's comment, and to the people a reply answers.

**Returns** `201`. When a reply would be too deep, put it under the comment above it and send that
as `parent_id`.

```json
{
  "id": 2,
  "parent_id": 1
}
```

**Errors**

| Status | When |
|---|---|
| 422 | As `errors.body` when it's empty or too long, or as `errors.parent_id` when the comment it answers was deleted |
| 403 | Comments are off |

---

## `DELETE /api/v1/classes/{classId}/posts/{postId}/comments/{commentId}`

**For** the person who wrote it, and the class's teacher. Its replies go with it.

**Returns** `200`. `replies_deleted` is how many replies went too.

```json
{
  "deleted": true,
  "replies_deleted": 0
}
```

**Errors:** `403` for someone else's comment, `404` when it's already gone.

---

## Text with formatting

`body` and `html` are simple HTML. Only these are used:

`p`, `br`, `strong`, `b`, `em`, `i`, `u`, `ul`, `ol`, `li` and `a` with an `href` that starts with
`http:`, `https:` or `mailto:`

**Clean it on your server before you save it.** Take out everything else, above all scripts,
`style` and `on…` attributes. Other people's phones and browsers show this text.
