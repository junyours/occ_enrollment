# OCC Student Information System

Student information and enrollment system for **Opol Community College**. The repository is named `occ_enrollment`, and the application includes enrollment, academic records, scheduling, grading, attendance, billing, and faculty evaluation workflows.

Laravel handles authentication, authorization, database access, and server-side workflows. React pages are rendered through Inertia, with Vite building the frontend assets.

## Main modules

| Area | Features represented in the application |
| --- | --- |
| Academic setup | School years and semesters, departments, programs, curricula, subjects, year levels, and sections |
| Enrollment | Student enrollment, section assignment, enrolled subjects, and Certificate of Registration (COR) generation |
| Scheduling | Class, room, faculty, and subject schedules |
| Grades | Assessments, exams, grade submissions, verification, and grade change requests |
| Attendance | Class attendance, exports, and local pending changes that synchronize when connectivity returns |
| Student records | Student profiles, academic records, Form 9, and Transcript of Records (TOR) preparation and printing |
| Billing | Billing periods, student balances, payments, allocations, and transaction history |
| Faculty evaluation | Questionnaires, evaluations, feedback analysis, rankings, and reports for Guidance and VPAA |
| NSTP | Components, sections, schedules, and grade workflows |
| Administration | User management, announcements, site settings, maintenance controls, and file management |
| Continue with SIS-OCC | Sign-in for other school systems through SIS-OCC (OAuth 2.0), with per-app rules managed by MIS |

Access is controlled through authentication and role/permission middleware. Screens are organized for students, faculty, registrars, program heads, administrative offices, and other assigned roles.

## Technology stack

| Layer | Tools |
| --- | --- |
| Backend | PHP 8.2+, Laravel 11, Laravel Sanctum, Laravel Passport |
| Frontend | React 18, Inertia 2, Vite 6, Tailwind CSS 3 |
| UI and client state | Radix/Base UI components, TanStack Query and Table, Zustand |
| Database | MySQL; historical migrations contain MySQL-specific SQL |
| Documents and spreadsheets | Laravel Dompdf, PhpSpreadsheet, and frontend printing/export libraries |
| Integrations | Google Drive, configurable mail delivery, and PWA assets |
| Tests | Pest and PHPUnit |

Dependency constraints are defined in `composer.json` and `package.json`. Use the committed lockfiles to reproduce dependency versions.

## Requirements

- PHP compatible with the Composer lockfile; the project declares `^8.2`.
- Composer 2.
- Node.js 22 and npm as a compatible baseline for the locked Vite toolchain.
- MySQL and a dedicated local development database.
- PHP extensions required by Composer, including `mbstring`, `gd`, `zip`, and XML/DOM support; enable `pdo_mysql` for the application and `pdo_sqlite` for SQLite-based tests.
- The `sodium` and `openssl` PHP extensions, for Laravel Passport. XAMPP ships `sodium` disabled: remove the `;` from `;extension=sodium` in `php.ini`.

The commands below run from the repository root. Environment file copying uses PowerShell syntax.

## Local setup

### 1. Install dependencies

```powershell
composer install
npm ci
composer check-platform-reqs
```

### 2. Configure a local environment

For a new checkout without an existing `.env`:

```powershell
Copy-Item .env.example .env
```

Update `.env` with local database credentials and a consistent application URL. For example:

```dotenv
APP_NAME="SIS - Opol Community College"
APP_ENV=local
APP_DEBUG=true
APP_TIMEZONE=Asia/Manila
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=occ_enrollment_local
DB_USERNAME=your_local_database_user
DB_PASSWORD="your_local_database_password"

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=sync
MAIL_MAILER=log
```

Generate a key for this new local environment and clear any previously cached configuration:

```powershell
php artisan key:generate
php artisan config:clear
```

Keep an existing environment's application key when maintaining that installation.

`QUEUE_CONNECTION=sync` runs queued work during the request and avoids requiring a local queue worker. Although `.env.example` defaults to the database queue, the checked-in migrations do not create its `jobs` table. Use the database queue only after its schema has been provisioned.

### 3. Prepare the database and initial accounts

Create the dedicated MySQL database named in `.env` before starting the application.

The repository contains historical schema and data migrations, including MySQL-specific statements. A complete installation from an empty database has not been verified. Review the migration history before applying it to a new local database; obtain a sanitized development database baseline from the project maintainer if needed.

For an existing development baseline, inspect the recorded migration state:

```powershell
php artisan migrate:status
```

After reviewing the pending migrations for that database:

```powershell
php artisan migrate
```

The configured database session/cache drivers require the `sessions`, `cache`, and `cache_locks` tables. Their migration is `database/migrations/0001_01_01_000001_create_cache_table.php`.

Provision development accounts and academic reference data intentionally. Public registration routes are currently disabled in `routes/auth.php`, and neither the migrations nor the seeders create accounts. To make test accounts on your own computer, see [Test accounts](docs/oauth/development.md#test-accounts).

### 4. Start development servers

With the local `QUEUE_CONNECTION=sync` setting above, start Laravel and Vite in two separate terminals:

```powershell
php artisan serve
```

```powershell
npm run dev
```

Open [http://localhost:8000](http://localhost:8000), or the address printed by Artisan if the default port is unavailable. Keep `APP_URL` aligned with the address you use.

After configuring an asynchronous queue and its backing schema, you can use the combined development script:

```powershell
composer dev
```

This script starts Laravel's development server, a queue listener, and Vite. It is intended for a configured asynchronous queue rather than the local synchronous setting above.

For features that serve files from the public storage disk, create its link:

```powershell
php artisan storage:link
```

On Windows, creating the link may require Developer Mode or the appropriate symbolic-link permission.

## Optional integrations

### Mail

The example environment uses `MAIL_MAILER=log`. Credential, password-reset, and email-change messages are written to application logs rather than delivered to an inbox. Configure the `MAIL_*` values for your mail service when testing actual delivery; see `config/mail.php`.

### Google Drive

Google Drive is used by file-management and document/photo workflows. Add these values to `.env` when those features are needed; they are read by `config/services.php` but are absent from the current `.env.example`:

```dotenv
GOOGLE_DRIVE_CLIENT_ID=
GOOGLE_DRIVE_CLIENT_SECRET=
GOOGLE_DRIVE_REFRESH_TOKEN=
GOOGLE_DRIVE_FOLDER_ID=
```

Use credentials with access to the configured folder, then run `php artisan config:clear` after changing local configuration. Supply real credentials privately.

### Continue with SIS-OCC

SIS-OCC can sign people in to other school systems, such as a library system or the CSG election, using OAuth 2.0 through Laravel Passport. MIS registers each app and its rules under **Integrations → Connected apps**.

To enable it on an installation, run the migrations and create Passport's signing keys once:

```powershell
php artisan migrate
php artisan passport:keys
```

The keys are written to `storage/oauth-private.key` and `storage/oauth-public.key`, which Git ignores. Keep them across deploys. The documentation for MIS, app developers, and server administrators is in [docs/oauth](docs/oauth/README.md).

### School website

The school website can show live enrollment totals. Any website may read them at `/api/v1/public/enrollment`, without a key. The guide for whoever makes the website, with an example to copy, is [docs/public-api.md](docs/public-api.md).

### PWA and attendance synchronization

PWA settings live in `config/pwa.php`, with browser assets in `public/manifest.json`, `public/sw.js`, and `public/offline.html`. The service worker provides an offline navigation fallback; it does not make every SIS screen available offline.

Attendance includes IndexedDB-backed pending changes and synchronization through the authenticated layout. This is separate from the service worker's offline fallback.

## Folder structure

```text
occ_enrollment/
|-- app/
|   |-- Console/Commands/     Custom Artisan commands
|   |-- Http/
|   |   |-- Controllers/     Feature and role controllers
|   |   |-- Middleware/      Authentication, roles, permissions, maintenance
|   |   |-- Requests/        Form request validation
|   |   `-- Services/        Existing Drive and TOR photo services
|   |-- Mail/                Mail message classes
|   |-- Models/              Eloquent models
|   |-- Providers/           Service providers and shared application setup
|   |-- Services/            Account, feedback, and file-management services
|   `-- helpers.php          Composer-autoloaded helpers
|-- bootstrap/               Application routing and middleware registration
|-- config/                  Application and integration configuration
|-- database/
|   |-- factories/           Test data factories
|   |-- migrations/          Schema and historical data changes
|   `-- seeders/             Data/account seeders requiring review before use
|-- docs/
|   |-- oauth/               Continue with SIS-OCC guides
|   |-- public-api.md        Enrollment totals for the school website
|   `-- prototypes/          Clickable design prototypes
|-- public/                  Web entry point, public assets, and PWA files
|-- resources/
|   |-- css/                 Application styles
|   |-- images/              Source images
|   |-- js/
|   |   |-- Components/      Shared UI and navigation configuration
|   |   |-- hooks/           Shared React hooks
|   |   |-- Layouts/         Authenticated and guest application shells
|   |   |-- Lib/             Utilities and address lookup data
|   |   |-- Pages/           Inertia screens and feature-specific helpers
|   |   `-- app.jsx          React/Inertia entry point
|   `-- views/               Root Blade view, email templates, and PDF views
|-- routes/                  Web, API, auth, console, and feature route files
|-- scripts/                 Development helpers, such as `npm run ip`
|-- storage/                 Runtime files, caches, logs, and stored files
`-- tests/                   Feature and unit tests
```

### Finding the code for a feature

- Start at `routes/web.php` and its included feature route files for browser workflows. Token-authenticated mobile and CSG attendance endpoints are defined in `routes/api.php`. What the SIS mobile app sends and expects back is described in [docs/mobile-api](docs/mobile-api/README.md). The OAuth endpoints for Continue with SIS-OCC are in `routes/oauth.php`; see [docs/oauth/server-setup.md](docs/oauth/server-setup.md#code-map).
- Follow the route to a controller under `app/Http/Controllers/`, then to its models and services.
- Inertia page names resolve to `resources/js/Pages/<name>.jsx`. Match the spelling and capitalization used by `Inertia::render()`.
- The `@/` frontend import alias points to `resources/js/`. Shared UI primitives are in `Components/ui/`, and role navigation is configured in `Components/Config/menuConfig.js`.
- Both `App\Services` and `App\Http\Services` currently exist, including separate `GoogleDriveService` classes. Check the full namespace when following or adding an import.

## Development commands

| Command | Purpose |
| --- | --- |
| `composer dev` | Start Laravel, the queue listener, and Vite together after configuring an asynchronous queue |
| `php artisan serve` | Start the Laravel development server |
| `npm run dev` | Start Vite with frontend hot reload |
| `npm run ip` | Write this computer's current IP address into the `.env` of the SIS and of the mobile app (the `sis-mobile-app` folder beside this one). Run it after changing networks, then restart both servers. Windows only |
| `npm run build` | Generate production frontend assets in `public/build/` |
| `php artisan route:list` | Inspect registered routes and middleware |
| `php artisan config:clear` | Clear cached environment configuration |
| `php artisan queue:listen --tries=1` | Process queued jobs when using a provisioned asynchronous queue |
| `php artisan test` | Run tests on an in-memory SQLite database; see [Testing](#testing) |
| `php artisan schedule:work` | Run the automatic jobs while testing; see [Automatic jobs](#automatic-jobs-scheduler) |
| `php artisan passport:keys` | Create the signing keys for Continue with SIS-OCC, once per installation |

## Testing

Tests are configured in `phpunit.xml` and `tests/Pest.php`. Existing suites cover authentication/password flows, profile behavior, school-year management, and TOR photo services.

**Tests never use the database in `.env` by default.** `phpunit.xml` sets `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`. This matters because the Pest feature tests use `RefreshDatabase`, which runs `migrate:fresh` and drops every table in whatever database it's given.

```powershell
php artisan config:clear
php artisan test
```

Historical migrations depend on MySQL, so the Pest feature tests that use `RefreshDatabase` can't build their schema in SQLite and fail. Some starter authentication tests also reference registration/email-verification routes that are currently disabled; full-suite success has not been established by this documentation.

To run those tests against MySQL, create a **disposable** database and name it in the shell for that run only. Values in `.env` and `.env.testing` don't override `phpunit.xml`; shell variables do:

```powershell
try { $env:DB_CONNECTION = 'mysql'; $env:DB_DATABASE = 'occ_enrollment_test'; php artisan test } finally { Remove-Item Env:DB_CONNECTION, Env:DB_DATABASE }
```

Never name a database you want to keep: `RefreshDatabase` empties it. Other test settings, such as a separate application key, can go in an untracked `.env.testing`; keep it out of commits.

These tests build their own SQLite in-memory schema or avoid the database entirely, and run safely on their own:

```powershell
php artisan test --filter=SchoolYearManagementTest
php artisan test --filter=ContinueWithSisOccTest
php artisan test --filter=MisUserIdNumberTest
php vendor/phpunit/phpunit/phpunit tests/Unit/TorPhotoServiceTest.php
```

`SchoolYearManagementTest`, `ContinueWithSisOccTest` (Continue with SIS-OCC) and `MisUserIdNumberTest` require `pdo_sqlite`. `TorPhotoServiceTest` uses an isolated container and fakes without loading the application, a real database, or network services.

## Serving a built application

Build frontend assets with `npm run build`. Configure the web server's document root to `public/` and allow the application to write to `storage/` and `bootstrap/cache/`.

For a production installation, set `APP_ENV=production`, `APP_DEBUG=false`, and the correct `APP_URL`. Keep the installation's existing application key, configure real mail/integration credentials, and review database changes before applying them. If using an asynchronous queue, provision its backing schema and run a managed worker.

Before putting the site behind a proxy (Cloudflare, a load balancer), set the trusted proxies in `bootstrap/app.php`. Without them, every visitor seems to come from one address, and 100 wrong passwords in 10 minutes keep the whole school from signing in (`App\Services\WrongPasswords`).

### Automatic jobs (scheduler)

Some work runs by itself at set times. Set this up **once per server**; the server then runs it every minute.

On Linux, add this line with `crontab -e`, using the SIS folder on that server:

```text
* * * * * cd /path/to/sis && php artisan schedule:run >> /dev/null 2>&1
```

On Windows, use Task Scheduler to run `php artisan schedule:run` in the SIS folder every minute.

| When | What runs | Without the scheduler |
| --- | --- | --- |
| Every minute | Posts scheduled class announcements | They're posted the next time someone opens the app |
| Every 5 minutes | Deploys verified midterm grades whose date has come | They stay verified until the registrar deploys them |
| Daily, 8:00 AM | Reminds teachers with unsubmitted grades, 3 days and 1 day before grade upload closes | No reminders are sent |
| Daily, 2:30 AM | Deletes old Continue with SIS-OCC codes and tokens | They pile up in the database |

The jobs are defined in `routes/console.php`. Times follow `APP_TIMEZONE`. `php artisan schedule:list` shows each job and when it runs next. To run them on your own computer while testing, keep `php artisan schedule:work` open; it acts on the database in `.env`.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| Database connection fails | Confirm MySQL is running and the `DB_*` values identify the intended local database; clear cached configuration after changes. |
| Missing session/cache tables | Check the database baseline and the migration that creates `sessions`, `cache`, and `cache_locks`. |
| Queue reports a missing `jobs` table | Use `QUEUE_CONNECTION=sync` locally or provision the database queue schema before starting its listener. |
| Verified midterm grades aren't deployed on their date, or grade reminders don't arrive | Set up the [scheduler](#automatic-jobs-scheduler) on the server. |
| Vite manifest or frontend assets are missing | Run `npm run dev` during development or `npm run build` to generate built assets. |
| Signing in says “Too many wrong passwords from this internet connection” | 100 wrong passwords came from that address within 10 minutes; `storage/logs/laravel.log` says which address. It ends by itself. `php artisan cache:clear` ends it at once. |
| Credential or reset emails never arrive | `MAIL_MAILER=log` writes messages locally; configure a delivery service to send them. |
| Drive features report missing configuration or access | Check the four `GOOGLE_DRIVE_*` values and the credential's access to the configured folder. |
| A page cannot be resolved by Inertia | Compare the controller's page name with the path and capitalization under `resources/js/Pages/`. |
| Continue with SIS-OCC fails with a missing key file | Run `php artisan passport:keys` once on that installation, or set `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY`. |
| Composer or Passport reports that `sodium` is missing | Enable the `sodium` PHP extension and restart the web server. |
| Someone can't sign in to another school app | See [Helping someone who can't sign in](docs/oauth/mis-guide.md#helping-someone-who-cant-sign-in). |
