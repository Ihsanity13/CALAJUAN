# Calajuan on Supabase

The same Laravel app runs on two databases:

| | Development (local) | Production (Supabase) |
|---|---|---|
| Settings file | `.env` | `.env.production` (from `.env.production.example`) |
| Database | PostgreSQL on this computer (`calajuan`) | Supabase PostgreSQL (session pooler, SSL required) |
| Photos and avatars | `storage/app/public` (disk `public`) | Bucket `calajuan-photos`, public to view |
| Owner permits | `storage/app/private` (disk `local`) | Bucket `calajuan-documents`, private |
| How to use it | `php artisan serve` | `php artisan serve --env=production` |

Both settings files are git-ignored; only the `.example` templates are on GitHub.
The code never names a disk: it asks `App\Support\Media`, which follows
`MEDIA_DISK` and `DOCUMENTS_DISK`.

## Setting it up

1. Create a project at supabase.com (region: Southeast Asia, Singapore).
2. `cp .env.production.example .env.production`, then fill in:
   - **Connect > Session pooler**: host, `postgres.<project ref>` user, and the database password.
   - **Project Settings > Storage > S3 access keys**: key and secret; `SUPABASE_URL` is `https://<project ref>.supabase.co`.
3. `php artisan key:generate --env=production`
4. Copy the data across: `php artisan calajuan:copy-to-supabase`
   (or start empty with `php artisan migrate --env=production --seed`).

## Copying the data (backup and restore)

`php artisan calajuan:copy-to-supabase`:

1. backs up the local database with `pg_dump` (into `database/scripts/backups/`, git-ignored),
2. restores it into Supabase with `pg_restore` in one transaction (all or nothing),
3. runs the migrations Supabase doesn't have yet,
4. compares the row counts of the main tables in both databases (the restore is proven when they match),
5. uploads the photos, avatars and permits to the buckets.

The local database is only read. Passwords are passed to the PostgreSQL tools
through environment variables and never printed.

## Row level security (RLS)

Migration `2026_12_08_100000_lock_tables_with_row_level_security`:

- **Every table has RLS switched on**, locally and on Supabase.
- **Why:** Supabase also publishes every table through its own web API (PostgREST),
  reachable with the public `anon` key. Without RLS, anyone with that key could read
  users' emails and password hashes or change places. With RLS on and no policy, that
  API returns no rows.
- **Public read policies** (`"Public can view"`, for the `anon` and `authenticated` roles)
  open only what the public site already shows: categories, interests, approved places
  and their photos, hours and interests. Pending or rejected places stay hidden.
- **Laravel** connects as the tables' owner, which RLS doesn't restrict, so the app's
  own rules decide what each account may do: the `role` and `owner.verified`
  middleware, `DestinationPolicy`, and owner checks in the controllers (an owner edits
  only their places; a visitor sees only their own saved places and plans).
- New tables need RLS too: a test (`SupabaseReadyTest`) fails if any table is left without it.

## Storage policies

- `calajuan-photos`: public bucket, 4 MB per file, JPEG/PNG/WebP only (the same limits
  as the upload forms). Being public, each photo opens from its public link with no
  policy. No policies at all, so the anon key can't list the bucket's files (the old
  `"Public can view Calajuan photos"` policy allowed listing; migration
  `2026_12_12_000000_stop_listing_photo_bucket_files` removed it).
- `calajuan-documents`: private bucket, 5 MB, JPEG/PNG/WebP/PDF. No policies, so only
  the app (with its S3 keys) can read a permit, and it shows it to admins only.
- Neither bucket has insert, update or delete policies: only the app uploads or deletes.
