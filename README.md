# Calajuan

A tourism guide for **Calauan, Laguna**: find places to go, save the ones you like,
read and write reviews, and plan a day out with real opening hours, costs and road
routes. Local business owners list and update their own places; the municipal admin
approves what goes live.

**Live site: [calajuan.onrender.com](https://calajuan.onrender.com)**

> It runs on free hosting, which sleeps when nobody has visited for 15 minutes.
> The first page after that can take up to a minute to load; after that it's quick.

- **Website and API:** Laravel 13 (PHP 8.3), Blade, plain CSS and JavaScript
- **Database:** PostgreSQL on this computer for development, **Supabase** for production
- **Phone app:** Flutter, in [`mobile/`](mobile/), using the API in [`docs/api.md`](docs/api.md)

| Document | What's in it |
|---|---|
| [docs/rubric-evidence.md](docs/rubric-evidence.md) | Each rubric criterion, where it is, and how to show it |
| [docs/erd.md](docs/erd.md) | The database diagram, keys, constraints and indexes |
| [docs/supabase.md](docs/supabase.md) | Production on Supabase, row level security, storage buckets |
| [docs/api.md](docs/api.md) | The REST API used by the phone app |
| [docs/environments.md](docs/environments.md) | Development, staging and production, and moving a change through them |
| [docs/backups.md](docs/backups.md) | Backing up the live database, the weekly check, restoring |
| [docs/email.md](docs/email.md) | The two account emails (reset password, confirm email) and Brevo |

---

## Try it

1. Open [calajuan.onrender.com](https://calajuan.onrender.com). As a guest you can browse
   **Explore** and search the places.
2. **Register** as a *Visitor* with an email you can open. Calajuan emails you a link to
   confirm it (check Spam if it isn't in your inbox). Until you open it you can look
   around, but saving places and writing reviews wait.
3. As a visitor: open a place, save it, write a review, set your preferences for
   recommendations, and build a day out in **Plan a trip**.
4. To see the business side, register as a *Business owner* and send a business permit;
   an admin approves it before you can add places.
5. Forgot your password? Use **Forgot password?** on the log-in page; the link works for 60 minutes.

Admin accounts aren't public. Ask the Calajuan team for a demo admin login.

## Who uses it

| Account | Can do | Lands on |
|---|---|---|
| **Guest** | Browse Explore and search places | Home |
| **Visitor** (`user`) | Everything a guest can, plus open place pages, plan trips, save places (want to go / been there, with notes), review (1 to 5 stars), save trip plans, get recommendations from their preferences. Saving and reviews need a confirmed email | Home |
| **Business owner** (`owner`) | Apply with a business permit; once verified, submit places and suggest edits to their own places. Edits wait for approval | My places |
| **Admin** (`admin`) | Approve or reject places, edits and owners; manage places, categories and interests; remove reviews | Dashboard |

Owner and admin accounts are kept to their work: Explore and the trip planner send them
back to their own pages.

## Features

- **Explore:** search, categories, experiences, budget and sort; place cards with ratings and price
- **Place pages:** photos, hours and "open now", contact details, map, reviews, weather, nearby food
- **Directions:** road routes and turn-by-turn steps (TomTom) by car or on foot
- **Trip planner:** "build it for me" or "I know where"; checks opening hours, time and budget,
  warns and suggests swaps; tricycle fares (₱15 a person, or ₱60 a special ride)
- **Saved:** want to go / been there, notes, and saved trip plans
- **Recommendations** from each visitor's preferred categories, interests, price and distance
- **Owner and admin workflow:** submissions, edit approvals, owner verification with private permit files
- **Accounts:** forgot password by email, confirm your email on sign-up, show/hide password
- Light and dark mode, phone layout with a tab bar, the site's own confirm dialogs, field errors
  and error pages (404, 403, 419, 429, 500, 503)

---

## Run it on your computer

Needs PHP 8.3+, Composer and PostgreSQL (Laragon works).

```bash
composer install
cp .env.example .env            # then set DB_PASSWORD (and TOMTOM_API_KEY for routes)
php artisan key:generate
php artisan migrate --seed      # tables + starter categories, interests and places
php artisan storage:link        # makes uploaded photos reachable at /storage
php artisan serve               # http://127.0.0.1:8000
```

The seeders create sample places; register an account to use the visitor features.

### Run the tests

```bash
php artisan test
```

There are 301 tests in 32 files (PHPUnit), all passing. They run on a separate
`calajuan_test` database. The feature tests (`tests/Feature`) cover every main feature:
create, read, update and delete for places, reviews, saved places and plans; validation
and mass assignment; who may do what for each role; the trip planner; the API; and row
level security. The unit tests (`tests/Unit`) check small pieces on their own: price and
time formatting, the planner's visit estimates, and the trusted proxy list.

---

## How a request flows (MVC)

```
Browser ─► routes/web.php ─► middleware ─► controller ─► form request ─► model / service ─► Blade view ─► JS
```

Example: posting a review on a place page.

1. **Route** (`routes/web.php`): `POST /destinations/{destination}/review`, named `reviews.store`.
2. **Middleware:** `web` (session, cookies, **CSRF** check), `auth` (must be logged in),
   `role:user` (`EnsureUserHasRole`: only visitors review), `verified` (the email is confirmed).
3. **Controller:** `ReviewController@store`.
4. **Validation:** `ReviewRequest` (`rating` 1 to 5, `comment` up to 1,000 characters) runs
   before anything is saved; errors go back to the form and show in red under each field.
5. **Model:** `$request->user()->reviews()->create([... $request->validated()])`. Only the
   validated rating and comment are passed in, and the review is attached to the logged-in
   user and this place, so a form can't post as someone else or for another place
   (**mass assignment**; `Review::$fillable` lists the allowed columns).
6. **Database:** one review per person per place is enforced by a unique index too.
7. **Redirect + view:** back to the place page with a "saved" message; Blade escapes all text.
8. **JavaScript** (`public/js/forms.js`): checks fields before sending and asks before deleting.

Other pieces: `app/Services` holds the logic that isn't a single model's (trip planner,
routes, weather, recommendations, photos); `app/Policies/DestinationPolicy` decides who
may edit which place; the API (`routes/api.php`, `app/Http/Controllers/Api`) uses the
same models and services, with Sanctum tokens.

## Security

| Threat | Protection |
|---|---|
| **CSRF** | `@csrf` in every form; Laravel rejects posts without the session's token |
| **XSS** | Blade `{{ }}` escapes all output; the few `{!! !!}` only wrap text already passed through `e()` (to keep line breaks) |
| **SQL injection** | Eloquent and the query builder bind every value; the only raw SQL is fixed text with no user input |
| **Mass assignment** | Every model lists `$fillable`; `role`, `status` and owners are never fillable |
| **Who may do what** | `role` and `owner.verified` middleware, `DestinationPolicy`, owner checks (an owner edits only their own places) |
| **Passwords** | Bcrypt hashes; changing it requires the current one; deleting an account requires it too |
| **Forgotten passwords** | One-time reset link, stored only as a hash, works 60 minutes; the answer never says whether an email has an account; resetting logs out every phone and browser |
| **Fake sign-ups** | Saving and reviews need a confirmed email (signed link, works 3 days) |
| **Uploads** | Type and size checked (photos: JPG/PNG/WebP up to 4 MB; permits: also PDF, up to 5 MB); permits are stored privately |
| **Abuse** | Rate limits: 10 log-in or sign-up tries a minute, 5 reset emails a minute, the API, and route lookups |
| **Database API** | Row level security on every table (see [docs/supabase.md](docs/supabase.md)) |

---

## Development, staging and production

Three environments: this computer (development), **staging** (the `staging` branch, its own
Supabase project, sample data) and the live site (production, from `main`). How a change
moves through them: [docs/environments.md](docs/environments.md).

| | Development | Production |
|---|---|---|
| Settings | `.env` | `.env.production` (template: `.env.production.example`) |
| Database | Local PostgreSQL `calajuan` | Supabase PostgreSQL |
| Uploads | `storage/app` on this computer | Supabase Storage buckets |
| Emails | Written to `storage/logs/laravel.log` | Sent through Brevo |
| Runs on | `php artisan serve` | [Render](https://render.com) (Docker), from `main` |

Both settings files are git-ignored, so passwords never reach GitHub; on Render the
same settings are environment variables. Every push to `main` redeploys the live site
(`render.yaml`, `Dockerfile`, `docker/start.sh`), and the deploy runs new migrations.
Locally, `php artisan serve --env=production` runs the app against Supabase.

## Backup and restore

| Task | How |
|---|---|
| Back up the local database | `database/scripts/backup.bat` (`pg_dump`, custom format, timestamped file in `database/scripts/backups/`) |
| Restore a backup to check it | `database/scripts/restore.bat` (restores into `calajuan_restore_test`) |
| Copy everything to production | `php artisan calajuan:copy-to-supabase` |
| Back up the live database and prove it restores | `php artisan calajuan:backup-production` |
| Weekly live backup (encrypted, kept 90 days) | GitHub Action *Back up the live database* |

`calajuan:copy-to-supabase` backs up the local database, restores it into Supabase in
one transaction (all or nothing), runs new migrations, uploads the photos and permits,
and **compares the row counts of both databases** to prove the restore. Add
`--replace` to clear Supabase and copy again.

`calajuan:backup-production` backs up **Supabase**, restores the file into a throwaway
local database, compares the row count of **every table**, and deletes the copy.
A GitHub Action does the same every Monday and keeps the backup encrypted
(see [docs/backups.md](docs/backups.md), including how to restore one).

---

## Project layout

```
app/Http/Controllers   web pages (Admin/, Owner/ for those areas) and Api/ for the phone app
app/Http/Middleware    role checks, verified owners, work accounts
app/Http/Requests      validation rules
app/Models             Eloquent models
app/Services           trip planner, routes, weather, recommendations, photos, moderation
app/Support/Media.php  where uploads are stored (local disk or Supabase bucket)
database/migrations    the schema, in order
database/seeders       starter categories, interests and places
database/scripts       backup and restore
resources/views        Blade pages and components
public/css, public/js  the site's styles and scripts
tests/Feature, Unit    PHPUnit tests (feature and unit)
mobile/                the Flutter app
docs/                  ERD, Supabase, API, email
Dockerfile, render.yaml how Render builds and runs the live site
```
