# Where each rubric item is shown

One line per criterion: where it is in the code or docs, and how to show it during the
defense. Links open the file on GitHub. Live site: https://calajuan.onrender.com

## Database administration

| Criterion | Where it is | How to show it |
|---|---|---|
| **Local PostgreSQL and a production connection** | `.env` (local `calajuan`), `.env.production.example`, [`config/database.php`](../config/database.php); Supabase over SSL (`DB_SSLMODE=require`) | `php artisan migrate:status` (local) and `php artisan migrate:status --env=production` (Supabase): the same list on both |
| **Separate environments** (dev, staging, production) | [docs/environments.md](environments.md), [`render.yaml`](../render.yaml) (two services: `calajuan` from `main`, `calajuan-staging` from `staging`) | Open the staging site (yellow "Staging" bar, sample data) next to the live one |
| **Migrations that run locally and in production** | [`database/migrations`](../database/migrations) (34 files), [`docker/start.sh`](../docker/start.sh) runs `migrate --force` on every deploy | `migrate:status` on both (above); a push to `main` shows "Running migrations" in Render's log |
| **Row level security (RLS)** | [`2026_12_08_100000_lock_tables_with_row_level_security.php`](../database/migrations/2026_12_08_100000_lock_tables_with_row_level_security.php), explained in [docs/supabase.md](supabase.md) | Supabase > Authentication > Policies: RLS on every table, "Public can view" on the public tables only. Test: `SupabaseReadyTest::test_every_table_has_row_level_security_on` |
| **Storage buckets and storage policies** | Same migration (buckets `calajuan-photos` public, `calajuan-documents` private, with size and type limits); [`app/Support/Media.php`](../app/Support/Media.php); [`config/filesystems.php`](../config/filesystems.php) | Supabase > Storage: both buckets, with no storage policies (photos open from their public links; nobody can list the files). A permit opens only for an admin (Approvals > an owner > Document) |
| **Backup and restore, restore proven** | [`BackupProduction.php`](../app/Console/Commands/BackupProduction.php), [weekly GitHub Action](../.github/workflows/backup-production.yml), [docs/backups.md](backups.md); local scripts [`database/scripts`](../database/scripts) | `php artisan calajuan:backup-production`: backs up Supabase, restores into a throwaway database, **row counts of all 24 tables match**. Or GitHub > Actions > a green run > the counts table |
| **ERD** | [docs/erd.md](erd.md) (GitHub draws the diagram) | Open it on GitHub |
| **Indexes and constraints** | Foreign keys with CASCADE / SET NULL / RESTRICT; unique and partial unique indexes; CHECK constraints ([`add_checks_and_category_index`](../database/migrations/2026_10_25_201348_add_checks_and_category_index.php), [`one_primary_image_index`](../database/migrations/2026_11_18_121741_add_one_primary_image_index_to_destination_images.php), [`unique_lower_name`](../database/migrations/2026_10_14_202148_add_unique_lower_name_to_categories_table.php)); the "Keys and rules" table in [docs/erd.md](erd.md) | Try to review a place twice, or add the category "café" when "Café" exists: the database refuses both |

## Web application (MVC, testing, security)

| Criterion | Where it is | How to show it |
|---|---|---|
| **Request flow** route → middleware → controller → model → view → JS | Traced step by step in the [README](../README.md#how-a-request-flows-mvc) (posting a review); [`routes/web.php`](../routes/web.php), [`app/Http/Middleware`](../app/Http/Middleware), [`app/Http/Controllers`](../app/Http/Controllers), [`app/Models`](../app/Models), [`resources/views`](../resources/views), [`public/js`](../public/js) | Post a review live, then walk through the README trace |
| **Unit tests (PHPUnit)** | [`tests`](../tests): 35 test files, 356 tests (3 unit test files, the rest feature tests), on their own database `calajuan_test`. CRUD for places, reviews, saved places and plans; roles; the planner; the API; emails; error pages; form rules; junk input. The app has 11 tests of its own in [`mobile/test`](../mobile/test) | `php artisan test`: all pass. In `mobile/`: `flutter test` |
| **Validation and mass assignment** | 11 form requests in [`app/Http/Requests`](../app/Http/Requests); every model lists `$fillable` (`role` and `status` never are) | Submit an empty form: messages under each field. Code: [`User.php`](../app/Models/User.php) `#[Fillable]` |
| **Form checks** (letters in a name, digits in a phone number, a full email) | One set of rules for the website and the API: [`FormRules.php`](../app/Support/FormRules.php); the browser checks the same patterns first ([`forms.js`](../public/js/forms.js)), and the app has its own copy ([`validators.dart`](../mobile/lib/validators.dart)) | On Register, type `12345` as the name: "Enter your name using letters." Tests in `FormRulesTest` |
| **Error handling** | [`FriendlyErrors.php`](../app/Exceptions/FriendlyErrors.php) (lost database, double submit, bad addresses), [`UploadFailed.php`](../app/Exceptions/UploadFailed.php), our own pages in [`resources/views/errors`](../resources/views/errors) | Open `/destinations/abc`: a 404 page, not a crash. Turn off Wi-Fi: the offline bar appears. Tests in `ErrorHandlingTest`, `BadInputTest` (junk typed into every address) |
| **Accessibility** | Skip link, labels on every field, visible keyboard focus, light and dark themes ([`app.css`](../public/css/app.css), [`layouts/app.blade.php`](../resources/views/layouts/app.blade.php)). Checked on 13 December 2026 with axe-core 4.10: 33 pages (guest, visitor, owner, admin), light and dark, computer and phone width, no problems found; no sideways scrolling at 320 px | Press Tab on any page: "Skip to content" comes first, then a ring shows where you are. Or run Lighthouse > Accessibility in Chrome |
| **API design** | [`routes/api.php`](../routes/api.php) (versioned `/api/v1`, Sanctum tokens, rate limits), [docs/api.md](api.md); used by the Flutter app in [`mobile/`](../mobile) | `curl https://calajuan.onrender.com/api/v1/places` |
| **File uploads and validation** | [`AvatarService`](../app/Services/AvatarService.php), [`DestinationPhotoService`](../app/Services/DestinationPhotoService.php), [`OwnerVerificationService`](../app/Services/OwnerVerificationService.php) (type, size, dimensions; permits stored privately) | Upload a `.txt` as a profile photo: refused. Tests in `AccountTest`, `OwnerApiTest` |
| **CSRF, XSS, SQL injection** | `@csrf` in every form; Blade escapes output; Eloquent binds every value. Table in the [README](../README.md#security) | Error page 419 for an expired form; a review with `<script>` shows as plain text |
| **Authentication and roles** | Visitor / business owner / admin; [`EnsureUserHasRole`](../app/Http/Middleware/EnsureUserHasRole.php), [`EnsureOwnerIsVerified`](../app/Http/Middleware/EnsureOwnerIsVerified.php), [`DestinationPolicy`](../app/Policies/DestinationPolicy.php); forgot password and email confirmation ([docs/email.md](email.md)) | Log in as a visitor and open `/admin`: "This page isn't open to you" (403) |
| **Deployment and environment config** | [`Dockerfile`](../Dockerfile), [`render.yaml`](../render.yaml), [`docker/start.sh`](../docker/start.sh), `.env.example`, `.env.production.example`; secrets only in Render and git-ignored files | Render dashboard: both services, their Environment (values hidden) |
| **Documentation** | [README](../README.md), [docs/](.) (ERD, API, Supabase, environments, backups, email, this page) | The README's "Try it" section |

## Demo accounts

The demo logins (`admin@calajuan.test`, `owner@calajuan.test`, `user@calajuan.test`) have
**strong passwords on the live site**, kept by the team and not written here. On staging
they use the `SEED_PASSWORD` set in Render; on a local copy, `password`.
