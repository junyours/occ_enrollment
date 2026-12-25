# The mobile app's API

The SIS mobile app is for students and teachers. It gets everything it shows from the school's
system through the 63 requests in this guide.

The app doesn't care how that system is built. Any school's system can work with it, in any
programming language, as long as it answers these requests in the same way. This guide says what
the app sends and what it expects back, so you never have to read this SIS's code.

This guide covers the server only. The app itself also has the school's name, logos and colours
in its own code.

## How to use it

1. Read [Rules for every request](basics.md) first: the address, sign-in tokens, dates and errors.
2. Build the [first requests](#build-these-first). After those, people can sign in and look around.
3. Set the app's `EXPO_PUBLIC_API_URL` to your server, for example `https://sis.example.edu/api`,
   and try it.
4. Build the rest one page at a time. For parts your school doesn't have, see
   [Parts you can leave out](#parts-you-can-leave-out).

## Pages

| Page | What it covers |
|---|---|
| [Rules for every request](basics.md) | Address, headers, tokens, IDs, dates, errors, limits |
| [Sign-in](sign-in.md) | The app's settings, signing in and out, first password, forgotten password |
| [Classes](classes.md) | The classes a person takes or teaches, and a class's students |
| [Posts](posts.md) | A class's announcements and their comments |
| [Classwork](classwork.md) | Assignments and materials, files, turning work in, checking it |
| [Attendance](attendance.md) | A student's own record, and a teacher taking attendance |
| [Grades](grades.md) | A student's grades, and a teacher entering and submitting them |
| [Evaluation](evaluation.md) | Students evaluating their instructors |
| [Dashboard](dashboard.md) | A teacher's first screen, and absence notices |
| [Alerts](alerts.md) | The notifications in the Alerts tab |

## Build these first

These are what the app asks for as soon as it opens, before anyone taps anything.

| When | Requests |
|---|---|
| The app opens | `GET /api/v1/app/config`, `GET /api/v1/auth/me` |
| Signing in | `POST /api/v1/auth/login`, `POST /api/v1/auth/logout` |
| Every screen (the number on the Alerts tab, asked again every minute) | `GET /api/v1/notifications/counts` |
| A student's Home | `GET /api/v1/classes`, `GET /api/v1/tasks`, `GET /api/v1/posts/latest`, `GET /api/v1/grades/new`, `GET /api/v1/evaluation` |
| A teacher's Dashboard | `GET /api/v1/dashboard`, `GET /api/v1/classes` |

## Parts you can leave out

If your school doesn't have a part, answer with "nothing here" instead of an error. The app then
shows an empty screen with a short explanation, not a problem.

| Part | What to answer |
|---|---|
| NSTP | Never list a class with `"kind": "nstp"`. |
| Faculty evaluation | `GET /api/v1/evaluation`: `{"evaluation": null, "classes": []}`. Never send the grade status `evaluation_required`, and always send `can_evaluate: false`. |
| Posts | `GET /api/v1/posts/latest`: `{"items": []}`. `GET /api/v1/classes/{classId}/posts`: `{"items": [], "next_cursor": null}`. |
| Classwork | `GET /api/v1/tasks`: `{"items": []}`. `GET /api/v1/classes/{classId}/classwork`: `{"topics": [], "items": []}`. |
| Attendance | Students, `GET /api/v1/classes/{classId}/attendance`: `{"periods": []}`. Teachers, `GET /api/v1/classes/{classId}/attendance/meetings`: `{"meetings": [], "term": null, "web": "/"}`. |
| A student's grades | `GET /api/v1/grades`: `{"needs_details": false, "semesters": []}`. `GET /api/v1/grades/new`: every number `0` and `evaluation_open: false`. |
| A teacher's grades | `GET /api/v1/classes/{classId}/grades`: `404` with a `message`, such as "Enter grades on the website." The tab shows that sentence. |
| Alerts | `GET /api/v1/notifications`: `{"items": [], "next_cursor": null}`. `GET /api/v1/notifications/counts`: `{"unread": 0, "by_category": {}}`. |
| Forgotten password | `POST /api/v1/auth/forgot-password/find`: `422` with a message for `user_id_no`, such as "Ask the registrar to reset your password." It shows under the ID number. |

The tab or button itself stays in the app. Taking it away needs a change in the app.

## What the app takes for granted

These are this school's rules, built into the app's screens. If yours are different, the app has
to change too, not only your server.

| Rule | In the app |
|---|---|
| Grading periods | Two: `midterm` and `final` |
| Grades | 1.0 (highest) to 5.0 with one decimal, and 0.0 for dropped. A final rating up to 3.0 passes. |
| Checking grades | A teacher submits, someone verifies, and the registrar releases |
| Attendance marks | `present`, `late`, `absent`, `excused` |
| Handing in work | One kind for each assignment: files, answers to questions, or links |
| People | Two kinds: students and teachers |

## All requests

"Student" or "Teacher" means only they get an answer; "Both" means each sees their own side.

### Sign-in

| Request | For | What it does |
|---|---|---|
| [`GET /api/v1/app/config`](sign-in.md#get-apiv1appconfig) | Anyone | The oldest build that still works, whether the system is closed, and the time |
| [`POST /api/v1/auth/login`](sign-in.md#post-apiv1authlogin) | Anyone | Signs in |
| [`GET /api/v1/auth/me`](sign-in.md#get-apiv1authme) | Both | Who is signed in |
| [`POST /api/v1/auth/password`](sign-in.md#post-apiv1authpassword) | Both | A new account chooses its own password |
| [`POST /api/v1/auth/logout`](sign-in.md#post-apiv1authlogout) | Both | Signs out this phone |
| [`POST /api/v1/auth/forgot-password/find`](sign-in.md#1-post-apiv1authforgot-passwordfind) | Anyone | Forgotten password, step 1: finds the account |
| [`POST /api/v1/auth/forgot-password/code`](sign-in.md#2-post-apiv1authforgot-passwordcode) | Anyone | Step 2: emails a code |
| [`POST /api/v1/auth/forgot-password/verify`](sign-in.md#3-post-apiv1authforgot-passwordverify) | Anyone | Step 3: checks the code |
| [`POST /api/v1/auth/forgot-password/reset`](sign-in.md#4-post-apiv1authforgot-passwordreset) | Anyone | Step 4: saves the new password |

### Classes

| Request | For | What it does |
|---|---|---|
| [`GET /api/v1/classes`](classes.md#get-apiv1classes) | Both | The classes they take or teach this semester |
| [`GET /api/v1/classes/{classId}`](classes.md#get-apiv1classesclassid) | Both | One class |
| [`GET /api/v1/classes/{classId}/students`](classes.md#get-apiv1classesclassidstudents) | Teacher | The students in a class |

### Posts

| Request | For | What it does |
|---|---|---|
| [`GET /api/v1/posts/latest`](posts.md#get-apiv1postslatest) | Student | The newest posts of all their classes |
| [`GET /api/v1/classes/{classId}/posts`](posts.md#get-apiv1classesclassidposts) | Both | A class's posts |
| [`GET /api/v1/classes/{classId}/posts/{postId}`](posts.md#get-apiv1classesclassidpostspostid) | Both | One post with its comments |
| [`POST /api/v1/classes/{classId}/posts/{postId}/read`](posts.md#post-apiv1classesclassidpostspostidread) | Both | Marks one post as seen |
| [`POST /api/v1/classes/{classId}/posts/read`](posts.md#post-apiv1classesclassidpostsread) | Student | Marks all the class's posts as seen |
| [`POST /api/v1/classes/{classId}/posts`](posts.md#post-apiv1classesclassidposts) | Teacher | Posts something |
| [`PATCH /api/v1/classes/{classId}/posts/{postId}`](posts.md#patch-apiv1classesclassidpostspostid) | Teacher | Edits a post, or turns its comments on or off |
| [`DELETE /api/v1/classes/{classId}/posts/{postId}`](posts.md#delete-apiv1classesclassidpostspostid) | Teacher | Deletes a post |
| [`POST /api/v1/classes/{classId}/posts/{postId}/comments`](posts.md#post-apiv1classesclassidpostspostidcomments) | Both | Comments or replies |
| [`DELETE /api/v1/classes/{classId}/posts/{postId}/comments/{commentId}`](posts.md#delete-apiv1classesclassidpostspostidcommentscommentid) | Both | Deletes a comment |

### Classwork

| Request | For | What it does |
|---|---|---|
| [`GET /api/v1/tasks`](classwork.md#get-apiv1tasks) | Student | All their assignments |
| [`GET /api/v1/classes/{classId}/classwork`](classwork.md#get-apiv1classesclassidclasswork) | Both | A class's assignments and materials |
| [`GET /api/v1/classes/{classId}/classwork/{kind}/{itemId}`](classwork.md#get-apiv1classesclassidclassworkkinditemid) | Both | One assignment or material |
| [`POST /api/v1/classes/{classId}/classwork/assignments/{itemId}/draft`](classwork.md#post-apiv1classesclassidclassworkassignmentsitemiddraft) | Student | Saves answers or links before turning in |
| [`POST /api/v1/classes/{classId}/classwork/assignments/{itemId}/files`](classwork.md#post-apiv1classesclassidclassworkassignmentsitemidfiles) | Student | Adds a file to their work |
| [`DELETE /api/v1/classes/{classId}/classwork/assignments/{itemId}/files/{fileId}`](classwork.md#delete-apiv1classesclassidclassworkassignmentsitemidfilesfileid) | Student | Takes a file off their work |
| [`POST /api/v1/classes/{classId}/classwork/assignments/{itemId}/turn-in`](classwork.md#post-apiv1classesclassidclassworkassignmentsitemidturn-in) | Student | Turns their work in |
| [`GET /api/v1/classes/{classId}/files/{fileId}/link`](classwork.md#get-apiv1classesclassidfilesfileidlink) | Both | A link that opens a file for a few minutes |
| [`GET /api/v1/files/{fileId}`](classwork.md#get-apiv1filesfileid) | Anyone with the link | The file itself |
| [`GET /api/v1/classes/{classId}/classwork/assignments/{itemId}/student-work`](classwork.md#get-apiv1classesclassidclassworkassignmentsitemidstudent-work) | Teacher | Who turned an assignment in |
| [`GET /api/v1/classes/{classId}/classwork/assignments/{itemId}/student-work/{submissionId}`](classwork.md#get-apiv1classesclassidclassworkassignmentsitemidstudent-worksubmissionid) | Teacher | One student's work |
| [`PUT /api/v1/classes/{classId}/classwork/assignments/{itemId}/student-work/{submissionId}`](classwork.md#put-apiv1classesclassidclassworkassignmentsitemidstudent-worksubmissionid) | Teacher | Saves its score and feedback |

### Attendance

| Request | For | What it does |
|---|---|---|
| [`GET /api/v1/classes/{classId}/attendance`](attendance.md#get-apiv1classesclassidattendance) | Student | Their own attendance in a class |
| [`GET /api/v1/classes/{classId}/attendance/meetings`](attendance.md#get-apiv1classesclassidattendancemeetings) | Teacher | A class's meetings |
| [`PUT /api/v1/classes/{classId}/attendance/term`](attendance.md#put-apiv1classesclassidattendanceterm) | Teacher | Remembers the grading period they work on |
| [`POST /api/v1/classes/{classId}/attendance/meetings`](attendance.md#post-apiv1classesclassidattendancemeetings) | Teacher | Adds a meeting |
| [`GET /api/v1/classes/{classId}/attendance/meetings/{meetingId}`](attendance.md#get-apiv1classesclassidattendancemeetingsmeetingid) | Teacher | One meeting and its students |
| [`POST /api/v1/classes/{classId}/attendance/meetings/{meetingId}/start`](attendance.md#post-apiv1classesclassidattendancemeetingsmeetingidstart) | Teacher | Puts the students in an empty meeting |
| [`PUT /api/v1/classes/{classId}/attendance/meetings/{meetingId}/marks`](attendance.md#put-apiv1classesclassidattendancemeetingsmeetingidmarks) | Teacher | Saves marks |
| [`PATCH /api/v1/classes/{classId}/attendance/meetings/{meetingId}/status`](attendance.md#patch-apiv1classesclassidattendancemeetingsmeetingidstatus) | Teacher | Cancels a meeting or brings it back |
| [`PATCH /api/v1/classes/{classId}/attendance/meetings/{meetingId}/period`](attendance.md#patch-apiv1classesclassidattendancemeetingsmeetingidperiod) | Teacher | Moves a meeting to the other grading period |
| [`POST /api/v1/classes/{classId}/attendance/meetings/{meetingId}/lock`](attendance.md#post-apiv1classesclassidattendancemeetingsmeetingidlock) | Teacher | Locks a meeting for good |

### Grades

| Request | For | What it does |
|---|---|---|
| [`GET /api/v1/grades`](grades.md#get-apiv1grades) | Student | Their grades from every semester |
| [`GET /api/v1/grades/new`](grades.md#get-apiv1gradesnew) | Student | How many grades came out lately |
| [`GET /api/v1/classes/{classId}/grades`](grades.md#get-apiv1classesclassidgrades) | Teacher | A class's grade sheet |
| [`PUT /api/v1/classes/{classId}/grades/{period}`](grades.md#put-apiv1classesclassidgradesperiod) | Teacher | Saves grades as a draft |
| [`POST /api/v1/classes/{classId}/grades/{period}/submit`](grades.md#post-apiv1classesclassidgradesperiodsubmit) | Teacher | Hands the grades in |
| [`POST /api/v1/classes/{classId}/grades/{period}/unsubmit`](grades.md#post-apiv1classesclassidgradesperiodunsubmit) | Teacher | Takes them back to a draft |
| [`POST /api/v1/classes/{classId}/grades/{period}/change-requests`](grades.md#post-apiv1classesclassidgradesperiodchange-requests) | Teacher | Asks to change released grades |
| [`DELETE /api/v1/classes/{classId}/grades/{period}/change-requests/{requestId}`](grades.md#delete-apiv1classesclassidgradesperiodchange-requestsrequestid) | Teacher | Takes that request back |
| [`POST /api/v1/classes/{classId}/grades/{period}/change-requests/{requestId}/changes`](grades.md#post-apiv1classesclassidgradesperiodchange-requestsrequestidchanges) | Teacher | Sends the new grades once it's approved |

### Evaluation

| Request | For | What it does |
|---|---|---|
| [`GET /api/v1/evaluation`](evaluation.md#get-apiv1evaluation) | Student | The evaluation that's open, and their classes in it |
| [`GET /api/v1/evaluation/{studentSubjectId}`](evaluation.md#get-apiv1evaluationstudentsubjectid) | Student | One class's questions and answers |
| [`PUT /api/v1/evaluation/{studentSubjectId}/draft`](evaluation.md#put-apiv1evaluationstudentsubjectiddraft) | Student | Saves an unfinished evaluation |
| [`POST /api/v1/evaluation/{studentSubjectId}/submit`](evaluation.md#post-apiv1evaluationstudentsubjectidsubmit) | Student | Submits it |

### Dashboard

| Request | For | What it does |
|---|---|---|
| [`GET /api/v1/dashboard`](dashboard.md#get-apiv1dashboard) | Teacher | Today, what's waiting, and absent students |
| [`POST /api/v1/dashboard/students/{studentSubjectId}/absence-notice`](dashboard.md#post-apiv1dashboardstudentsstudentsubjectidabsence-notice) | Teacher | Tells a student about their absences |

### Alerts

| Request | For | What it does |
|---|---|---|
| [`GET /api/v1/notifications`](alerts.md#get-apiv1notifications) | Both | The list of alerts |
| [`GET /api/v1/notifications/counts`](alerts.md#get-apiv1notificationscounts) | Both | How many are unread |
| [`POST /api/v1/notifications/read`](alerts.md#post-apiv1notificationsread) | Both | Marks some as read |
| [`POST /api/v1/notifications/read-all`](alerts.md#post-apiv1notificationsread-all) | Both | Marks all as read |

## Keeping this guide right

`tests/Feature/Api/V1/MobileApiGuideTest.php` compares this guide with the SIS's routes. It fails
when a request is added, renamed or removed without the guide being changed, so a new request
always comes with its page here.

The examples are real answers from a test SIS with made-up people. No real student, teacher or
grade is in them.
