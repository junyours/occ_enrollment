# Sign-in

[Back to the list of pages](README.md) · [Rules for every request](basics.md)

Everything here except `GET /api/v1/auth/me`, `POST /api/v1/auth/password` and
`POST /api/v1/auth/logout` works without a token.

---

## `GET /api/v1/app/config`

The app reads this every time it opens, before sign-in: is this build still fine, is the system
closed, and what time is it.

**Returns** `200`

```json
{
  "timezone": "Asia/Manila",
  "server_time": "2026-12-10T10:20:00+08:00",
  "update": {
    "latest_build": 3,
    "minimum_supported_build": 2,
    "url": "https://sis.example.edu/app",
    "message": "A new version of the SIS app is out."
  },
  "maintenance": { "enabled": false, "roles": [] },
  "links": {
    "help": "https://sis.example.edu/help",
    "privacy_policy": "https://sis.example.edu/privacy",
    "terms": "https://sis.example.edu/terms"
  }
}
```

| Field | Meaning |
|---|---|
| `timezone` | The school's time zone |
| `server_time` | Your clock now. When the phone's clock is more than 2 minutes off, the app uses yours for "now", so today's classes are right. |
| `update.latest_build` | The newest build. An older app says that an update is out. |
| `update.minimum_supported_build` | The oldest build that still works. An older app can only update. |
| `update.url` | Where to get the newest build, or `null` |
| `update.message` | What the app says about the update, or `null` |
| `maintenance.enabled` | The system is closed |
| `maintenance.roles` | For whom: `student`, `instructor` or both |
| `links.help`, `links.privacy_policy`, `links.terms` | Pages in the app's Account screen. A `null` one isn't shown. |

---

## `POST /api/v1/auth/login`

**Body**

```json
{
  "user_id_no": "2025-00101",
  "password": "…",
  "device_name": "samsung SM-A546E"
}
```

| Field | Required | Meaning |
|---|---|---|
| `user_id_no` | Yes | The school ID number |
| `password` | Yes | |
| `device_name` | No | The phone's model, so sign-ins can be told apart |

**Returns** `200`, for a student:

```json
{
  "token": "1|kQ2v…",
  "password_change_required": false,
  "user": {
    "id": 101,
    "user_id_no": "2025-00101",
    "role": "student",
    "user_role": "student",
    "first_name": "Juan",
    "middle_name": "D.",
    "last_name": "Dela Cruz",
    "email": "juan.delacruz@example.edu"
  },
  "student": {
    "student_number": "2025-00101",
    "enrolled": true,
    "course": "BSIT",
    "year_level": 2,
    "section": "BSIT-2A",
    "department": "CIT"
  },
  "instructor": null,
  "terms": {
    "current": { "id": 10, "semester": "First", "start_year": 2026, "end_year": 2027 },
    "available": [
      { "id": 10, "semester": "First", "start_year": 2026, "end_year": 2027 },
      { "id": 9, "semester": "Second", "start_year": 2025, "end_year": 2026 }
    ]
  }
}
```

and for a teacher:

```json
{
  "token": "1|kQ2v…",
  "password_change_required": false,
  "user": {
    "id": 12,
    "user_id_no": "2019-0012",
    "role": "instructor",
    "user_role": "faculty",
    "first_name": "Maria",
    "middle_name": "E.",
    "last_name": "Santos",
    "email": "maria.santos@example.edu"
  },
  "student": null,
  "instructor": { "department": "CIT" },
  "terms": {
    "current": { "id": 10, "semester": "First", "start_year": 2026, "end_year": 2027 },
    "available": [{ "id": 10, "semester": "First", "start_year": 2026, "end_year": 2027 }]
  }
}
```

| Field | Meaning |
|---|---|
| `token` | Sent with every request from now on |
| `password_change_required` | `true`: the app opens the new password screen, and [`POST /api/v1/auth/password`](#post-apiv1authpassword) comes next |
| `user.id` | The person's number in your system |
| `user.user_id_no` | The school ID number |
| `user.role` | `student` or `instructor`. This decides which side of the app opens. |
| `user.user_role` | Your own name for the role |
| `user.first_name`, `user.middle_name`, `user.last_name` | Any of them can be `null` |
| `user.email` | Their email address, or `null` |
| `student` | Only for students, otherwise `null` |
| `student.student_number` | The student number |
| `student.enrolled` | Enrolled this semester |
| `student.course`, `student.year_level` | Such as `BSIT` and `2`, or `null` |
| `student.section` | Shown in their profile: this semester's, or their latest. Can be `null`. |
| `student.department`, `instructor.department` | The department's short name, or `null` |
| `instructor` | Only for teachers, otherwise `null` |
| `terms.current` | The semester now (`id`, `semester`, `start_year`, `end_year`), or `null` |
| `terms.available` | The semesters they had classes in, newest first |

The app doesn't show `user_role`, `email`, `student_number`, `enrolled`, `course`, `year_level`
or `terms` yet. `null` (or `false`, or an empty list) is fine for those.

**Errors**

| Status | `code` | When |
|---|---|---|
| 422 | | Wrong ID number or password, as `errors.user_id_no`. Say the same for both, so nobody can find out which IDs exist. |
| 403 | `ACCOUNT_SWITCHED_OFF` | The password is right, but the account is switched off. The app shows the `message`. |
| 403 | `ROLE_NOT_ALLOWED` | The password is right, but they're not a student or teacher |
| 503 | `MAINTENANCE` | The system is closed for their role |
| 429 | | Too many tries for this ID number, or too many wrong passwords from this [address on the internet](basics.md#limits). The app counts down the seconds in `Retry-After`, or shows the `message` when it's more than a minute. |

---

## `GET /api/v1/auth/me`

Who the token belongs to. The app asks when it opens, to notice a new name, section or role.

**Returns** `200`: the same as signing in, without `token` and `password_change_required`.

---

## `POST /api/v1/auth/password`

A new account chooses its own password before anything else. Only for accounts that must; it isn't
for changing a password later.

**Body**

```json
{
  "password": "…",
  "password_confirmation": "…"
}
```

**Returns** `200`: a `message`, `password_change_required: false`, and the same `user`, `student`,
`instructor` and `terms` as signing in. The token keeps working; the account's other sign-ins end.

**Errors**

| Status | When |
|---|---|
| 422 | As `errors.password`: shorter than 8, no capital or small letter, no number, longer than 72, not the same twice, or the same as the old one |
| 422 | As `errors.general`: this account doesn't need a new password |

```json
{
  "message": "The password field must be at least 8 characters. (and 2 more errors)",
  "errors": {
    "password": [
      "The password field must be at least 8 characters.",
      "The password field must contain at least one uppercase and one lowercase letter.",
      "The password field must contain at least one number."
    ]
  }
}
```

---

## `POST /api/v1/auth/logout`

Ends this sign-in only, not the person's other phones. No body.

**Returns** `204` with nothing in it.

---

## Forgotten password

Four steps. The first one gives the app a **ticket**, a long random text that stands for this one
attempt. The app sends it with each next step. Here it lasts 30 minutes, and each step starts
those 30 minutes again.

A ticket that's unknown or too old gets this, with status `410`. The app then starts over:

```json
{
  "message": "Your recovery session has expired. Find your account and request a new code.",
  "code": "RECOVERY_EXPIRED"
}
```

### 1. `POST /api/v1/auth/forgot-password/find`

**Body**

```json
{
  "user_id_no": "2026-00104"
}
```

**Returns** `200`

```json
{
  "ticket": "9fK2…",
  "account": {
    "user_id_no": "2026-00104",
    "masked_email": "e******n@example.edu",
    "name": "E*** T* T**"
  },
  "expires_in_minutes": 10,
  "max_attempts": 5
}
```

| Field | Meaning |
|---|---|
| `ticket` | For the next step. 64 characters here. |
| `account.user_id_no` | The ID number |
| `account.masked_email`, `account.name` | Enough to recognize, mostly hidden: anyone can type someone's ID number |
| `expires_in_minutes` | How long an emailed code works |
| `max_attempts` | How many wrong codes are allowed |

**Errors:** `422` as `errors.user_id_no` when there's no such account, or it has no email address.

### 2. `POST /api/v1/auth/forgot-password/code`

Emails a six-digit code. Also used to send another one.

**Body**

```json
{
  "ticket": "9fK2…"
}
```

**Returns** `200`. These times are Unix seconds:

```json
{
  "account": {
    "user_id_no": "2026-00104",
    "masked_email": "e******n@example.edu",
    "name": "E*** T* T**"
  },
  "server_time": 1796869200,
  "otp_sent": true,
  "code_verified": false,
  "expires_at": 1796869800,
  "resend_available_at": 1796869260,
  "expires_in_minutes": 10,
  "max_attempts": 5
}
```

| Field | Meaning |
|---|---|
| `account` | The same as in step 1 |
| `server_time` | Your clock now. The app uses it to count down on phones with a wrong clock. |
| `resend_available_at` | When another code can be asked for: here, after 60 seconds |
| `expires_at` | When this code stops working: here, after 10 minutes |
| `otp_sent`, `code_verified` | Where the attempt is. The app doesn't need them. |
| `expires_in_minutes`, `max_attempts` | The same as in step 1 |

**Errors:** `422` as `errors.general`: too soon, too many codes this hour (5 here), or the email
couldn't be sent.

### 3. `POST /api/v1/auth/forgot-password/verify`

**Body**

```json
{
  "ticket": "9fK2…",
  "otp": "246810"
}
```

**Returns** `200` with a **new** ticket. The old one stops working.

```json
{
  "ticket": "9fK2…"
}
```

**Errors:** `422` as `errors.otp`: a wrong code, an old one, or too many wrong ones.

```json
{
  "message": "Incorrect code. 4 attempts remaining.",
  "errors": { "otp": ["Incorrect code. 4 attempts remaining."] }
}
```

### 4. `POST /api/v1/auth/forgot-password/reset`

The new password has the same rules as [the first one](#post-apiv1authpassword).
`password_confirmation` is the same password typed again.

**Body**

```json
{
  "ticket": "9fK2…",
  "password": "…",
  "password_confirmation": "…"
}
```

**Returns** `200`. Every sign-in of this account ends, on phones and on the website.

```json
{
  "message": "Your password has been changed. Sign in with your new password."
}
```

**Errors:** `422` as `errors.password` for a password that breaks the rules, or as `errors.otp`
when the code wasn't checked yet.
