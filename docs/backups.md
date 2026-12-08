# Backing up the live database

Supabase's free plan keeps no backups you can restore yourself, so Calajuan makes its own.
Each backup is **proven**: it is restored into a fresh, empty database and the row count
of every table is compared with the live one. Supabase is only ever read.

| | When | Where the backup goes |
|---|---|---|
| `php artisan calajuan:backup-production` | Whenever you run it (before a big change, say) | `database/scripts/backups/` on this computer (git-ignored) |
| GitHub Action "Back up the live database" | Every Monday, 2:00 AM, or **Run workflow** by hand | The run's **Artifacts**, encrypted, kept 90 days |

## On this computer

```bash
php artisan calajuan:backup-production          # back up, restore into a throwaway copy, compare, delete the copy
php artisan calajuan:backup-production --keep   # keep the copy (calajuan_restore_check) to look around in
```

It reads the Supabase settings from `.env.production` and uses the local PostgreSQL
from `.env` for the throwaway copy. Example result:

```
1/3 Backing up the live database...
    Saved database/scripts/backups/production_20261208_135810.backup (115 KB)
2/3 Restoring it into a throwaway database (calajuan_restore_check)...
3/3 Comparing row counts, live vs restored:
| users | 6 | 6 | same |  ... 24 tables
24 tables checked: every count matches. The backup restores.
```

Two Supabase-only things are skipped in the check, because a plain PostgreSQL doesn't
have them: the row level security **policies** (they name Supabase's roles `anon` and
`authenticated`) and Supabase's own column setting `pg_attver`. Both are still in the
backup file, and a restore into Supabase brings them back.

## The weekly GitHub Action

[`.github/workflows/backup-production.yml`](../.github/workflows/backup-production.yml) does the
same on GitHub's servers, restoring into a PostgreSQL 17 it starts for the run. The run's
summary shows the table of counts; the run fails (and GitHub emails you) if a count
differs or the backup fails.

The repository is public, so the backup is **encrypted with AES-256** before it is
stored. Without the passphrase, the file is unreadable.

**Set it up once:** GitHub > the repository > **Settings > Secrets and variables > Actions >
New repository secret**, four times:

| Secret | Value |
|---|---|
| `PROD_DB_HOST` | `DB_HOST` from `.env.production` |
| `PROD_DB_USER` | `DB_USERNAME` from `.env.production` |
| `PROD_DB_PASSWORD` | `DB_PASSWORD` from `.env.production` |
| `BACKUP_PASSPHRASE` | A long passphrase. **Keep a copy somewhere safe**: without it no backup can be opened |

Then **Actions > Back up the live database > Run workflow** to try it.

GitHub pauses scheduled workflows in a repository with no activity for 60 days; a push
(or pressing **Enable workflow**) starts them again.

## Restoring a backup (if the live data is lost)

1. Download the backup: **Actions >** a green run **> Artifacts**, then unzip it.
2. Decrypt it (asks for the passphrase):
   ```bash
   gpg -o production.backup -d production_20261208_180000.backup.gpg
   ```
3. Look at it first, in a local database:
   ```bash
   createdb calajuan_from_backup
   pg_restore --no-owner -d calajuan_from_backup production.backup
   ```
   (Errors about `anon`, `authenticated` or `pg_attver` are the Supabase-only parts and can be ignored here.)
4. To put it back on Supabase, restore it there with `pg_restore --clean --if-exists --no-owner`
   using the settings from `.env.production`. Run the backup command first, so the current
   state is saved too.
