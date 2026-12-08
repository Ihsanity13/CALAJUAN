# Calajuan

A tourism guide for **Calauan, Laguna**: find places to go, save the ones you like,
read and write reviews, and plan a day out with real opening hours, costs and road
routes. Local business owners list and update their own places; the municipal admin
approves what goes live.

- **Website and API:** Laravel 13 (PHP 8.3), Blade, plain CSS and JavaScript
- **Database:** PostgreSQL on this computer for development, **Supabase** for production
- **Phone app:** Flutter, in [`mobile/`](mobile/), using the API in [`docs/api.md`](docs/api.md)

| Document | What's in it |
|---|---|
| [docs/erd.md](docs/erd.md) | The database diagram, keys, constraints and indexes |
| [docs/supabase.md](docs/supabase.md) | Production on Supabase, row level security, storage buckets |
| [docs/api.md](docs/api.md) | The REST API used by the phone app |

---

## Who uses it

| Account | Can do | Lands on |
|---|---|---|
| **Guest** | Browse Explore and the trip planner | Home |
| **Visitor** (`user`) | Everything a guest can, plus open place pages, save places (want to go / been there, with notes), review (1 to 5 stars), save trip plans, get recommendations from their preferences | Home |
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
- Light and dark mode, phone layout with a tab bar, the site's own confirm dialogs and field errors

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

The tests (PHPUnit, `tests/Feature`) run on a separate `calajuan_test` database and
cover every main feature: create, read, update and delete for places, reviews, saved
places and plans; validation and mass assignment; who may do what for each role; the
trip planner; the API; and row level security.

---

## How a request flows (MVC)

```
Browser ─► routes/web.php ─► middleware ─► controller ─► form request ─► model / service ─► Blade view ─► JS
```

Example: posting a review on a place page.

1. **Route** (`routes/web.php`): `POST /destinations/{destination}/review`, named `reviews.store`.
2. **Middleware:** `web` (session, cookies, **CSRF** check), `auth` (must be logged in),
   `role:user` (`EnsureUserHasRole`: only visitors review).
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
| **Uploads** | Type and size checked (photos: JPG/PNG/WebP up to 4 MB; permits: also PDF, up to 5 MB); permits are stored privately |
| **Abuse** | Rate limits: 10 log-in or sign-up tries a minute, the API, and route lookups |
| **Database API** | Row level security on every table (see [docs/supabase.md](docs/supabase.md)) |

---

## Development and production

| | Development | Production |
|---|---|---|
| Settings | `.env` | `.env.production` (template: `.env.production.example`) |
| Database | Local PostgreSQL `calajuan` | Supabase PostgreSQL |
| Uploads | `storage/app` on this computer | Supabase Storage buckets |
| Start | `php artisan serve` | `php artisan serve --env=production` |

Both settings files are git-ignored, so passwords never reach GitHub. The same
migrations run on both: `php artisan migrate` and `php artisan migrate --env=production`.

## Backup and restore

| Task | How |
|---|---|
| Back up the local database | `database/scripts/backup.bat` (`pg_dump`, custom format, timestamped file in `database/scripts/backups/`) |
| Restore a backup to check it | `database/scripts/restore.bat` (restores into `calajuan_restore_test`) |
| Copy everything to production | `php artisan calajuan:copy-to-supabase` |

`calajuan:copy-to-supabase` backs up the local database, restores it into Supabase in
one transaction (all or nothing), runs new migrations, uploads the photos and permits,
and **compares the row counts of both databases** to prove the restore. Add
`--replace` to clear Supabase and copy again.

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
tests/Feature          PHPUnit tests
mobile/                the Flutter app
docs/                  ERD, Supabase, API
```
