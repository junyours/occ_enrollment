# Rules for every request

[Back to the list of pages](README.md)

## Address

The app is built with one setting, the address of your API:

```
EXPO_PUBLIC_API_URL=https://sis.example.edu/api
```

Every request goes to that address plus `/v1/…`, so the class list is
`https://sis.example.edu/api/v1/classes`. In this guide it's written as `/api/v1/classes`.

The same address without `/api` is your website. The app opens pages there for the few things it
can't do itself: the paths you send in fields named `web`, and `/enrollment-record`.

Use HTTPS for a real server. Phones refuse plain `http://` in an installed app.

## What the app sends

| Header | Example | What it's for |
|---|---|---|
| `Accept` | `application/json` | Always answer with JSON, also for errors |
| `Authorization` | `Bearer 1\|kQ2v…` | Who is signed in. Not sent for the settings, signing in or a forgotten password. |
| `X-App-Build` | `3` | The app's build number, a whole number that goes up with each release |
| `X-App-Platform` | `android` | `android`, `ios` or `web` |

Bodies are JSON. The only exception is a file a student adds to their work, which is a normal
file upload (`multipart/form-data`).

The app waits 20 seconds for an answer, and 5 minutes for a file upload.

## Tokens

Signing in returns a `token`. Any text works: the app keeps it on the phone and sends it with
every request. It should work until the person signs out, their password is changed somewhere else,
or they can no longer use the app. Answer `401` for a token that doesn't work anymore; the app then
goes back to its sign-in screen.

**Check every request on your server.** Look up the person from the token, then check that the
class, post, assignment or grade is really theirs. Never trust an ID because the app sent it.

## Roles

The app knows two roles, sent as `role` when signing in:

- `student`
- `instructor`: anyone who teaches, whatever your school calls them

Someone who only works in an office gets `403 ROLE_NOT_ALLOWED`, because the app has no screens
for them.

## IDs

| ID | What it is |
|---|---|
| `classId` | One class this semester: one subject, one section, one teacher. Text, such as `cls_01m1qz7k…`. It never changes, and it's the same for the teacher and all the students. An NSTP class's ID must start with `nstp_`. |
| `student_subject_id` | One student **in one class**, a whole number. The same student has another one in every class. |
| Alert IDs | Text (UUIDs in this SIS) |
| All others | Whole numbers |

## Dates and times

| Kind | Format | Example |
|---|---|---|
| A moment | ISO 8601 **with the offset** | `2026-12-10T10:20:00+08:00` or `2026-12-10T02:20:00+00:00` |
| A day | `YYYY-MM-DD` | `2026-12-10` |
| A class time | `HH:MM`, 24-hour, in the school's time zone | `13:00` |

Any offset is fine: the app changes a moment to the phone's own time. Without an offset, the
time will be wrong. Only the code for a forgotten password uses another format, Unix seconds.

## Empty values

Always send every field. When there's nothing to put in it, send `null`, or `[]` for a list. A
missing field can break a screen.

The app ignores fields it doesn't know, so you may add your own.

## Long lists

Two lists come in parts of 20: [posts](posts.md) and [alerts](alerts.md). Each part has a
`next_cursor`. The app sends it back to get the next part, and stops when it's `null`. What's in
it is up to you; the app only passes it along.

## Private answers

Answers hold grades and names. Send `Cache-Control: private, no-store` with them, so no server on
the way keeps a copy.

## Errors

Use the normal HTTP status numbers and this shape:

```json
{
  "message": "Your ID number or password is incorrect.",
  "errors": { "user_id_no": ["Your ID number or password is incorrect."] }
}
```

| Field | Meaning |
|---|---|
| `message` | One sentence for the person. **The app shows it as it is**, so write it in plain words. |
| `errors` | Only with `422`: what's wrong with each field, as lists of sentences: always a list, even for one. The app shows them beside the field. |
| `code` | A fixed word for the app itself, in the cases below |

What the app does with each status:

| Status | `code` | Meaning | What the app does |
|---|---|---|---|
| 401 | | The token doesn't work | Signs out and shows the sign-in screen |
| 401 | `ACCOUNT_SWITCHED_OFF` | The MIS switched the account off | The same. End the token too. |
| 403 | `ROLE_NOT_ALLOWED` | Not a student or teacher (anymore) | The same. End the token too. |
| 403 | `PASSWORD_CHANGE_REQUIRED` | They must choose a new password first | Opens the new password screen |
| 403 | | They may not do this | Shows the `message` |
| 404 | | It isn't there, or it isn't theirs | Shows the `message` |
| 409 | | It was changed somewhere else, or can't be done anymore | Depends on the request; see its page |
| 422 | | Something in the body is wrong | Shows the sentences in `errors` beside the fields |
| 423 | | Attendance that is locked for good | Shows the `message` |
| 426 | `APP_UPDATE_REQUIRED` | This build of the app is too old | Covers the app with "Update the app", with a button to `update_url` |
| 429 | | Too many tries | Shows the `message`; signing in counts down the seconds in `Retry-After`, up to a minute |
| 503 | `MAINTENANCE` | The system is closed for this role | Covers the app with a maintenance screen |
| 500 and up | none | Something broke | Shows "The SIS had a problem. Try again in a moment.", never your `message` |
| 500 and up | any | Something you know about | Shows your `message` |

When the app gets no answer, or a 500, it asks again up to two times on its own. It only does that
for reading. Changes are in [The same request twice](#the-same-request-twice).

Examples:

```json
{
  "message": "This version of the app is no longer supported. Please update it to keep using the SIS.",
  "code": "APP_UPDATE_REQUIRED",
  "update_url": "https://sis.example.edu/app"
}
```

```json
{
  "message": "The SIS is under maintenance. Please try again later.",
  "code": "MAINTENANCE"
}
```

```json
{
  "message": "Change your password before continuing.",
  "code": "PASSWORD_CHANGE_REQUIRED",
  "password_change_required": true,
  "change_password_url": "https://sis.example.edu/password/change-required"
}
```

The app only needs `message` and `code` of the last one. `password_change_required` and
`change_password_url` are there for this SIS's other programs.

### Which requests can say "too old" or "closed"

- `426` can come from every request except the settings (`GET /api/v1/app/config`) and opening a
  file. The settings must always work, because that's where the app learns about an update.
- `503 MAINTENANCE` can come from signing in, `GET /api/v1/auth/me` and everything after sign-in.
- `403 PASSWORD_CHANGE_REQUIRED` can come from everything after sign-in, except choosing the new
  password and signing out.

## The same request twice

Phones lose their signal. The app can send a change, never get the answer, and send it again. So
these requests must be safe to receive twice:

| Request | How you know it's the same one |
|---|---|
| A new post | The same `request_id` |
| Attendance marks | The same `request_id` |
| Grades | The grade is already the one sent |
| A score and feedback | They are already the ones sent |
| Turning work in | It's already turned in |
| An absence notice | One was already sent for the same absences |

Answer the second one as if it were the first, and change nothing.

## `actor_id`: whose change is it?

Attendance and grades are saved on the phone first, then sent when there's a signal. By then,
another teacher may have signed in on the same phone. So these requests have the ID of the person
who made the change, as `actor_id`. It's the `user.id` from signing in. When it isn't the person
the token belongs to, answer `403` and save nothing.

## Limits

This SIS allows this many requests a minute, for each person. Yours can be different; answer
`429` with a `Retry-After` header when someone goes over.

| Requests | A minute |
|---|---|
| Signing in, by ID number and address on the internet | 10 |
| Each step of a forgotten password, and choosing a first password | 10 |
| The app's settings, a link to a file, opening a file | 60 |
| A new post | 20 |
| Editing or deleting posts | 60 |
| Comments | 30 |
| Saving a draft of classwork | 60 |
| Adding a file, turning work in | 20 |
| Taking a file off | 30 |
| A teacher checking work, attendance, grades (each) | 120 |
| Saving an evaluation draft | 120 |
| Submitting an evaluation | 20 |
| Absence notices | 30 |

Wrong passwords are also counted for the whole address, whichever ID numbers they were for. After 100
in 10 minutes, nobody can sign in from it until those 10 minutes are over. Without this, someone could
try one password on every student and never go over a limit. Right passwords don't count, because
people on the same Wi-Fi may share one address.
