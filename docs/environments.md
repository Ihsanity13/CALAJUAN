# Development, staging and production

Calajuan runs in three places. The code is the same; only the settings differ.

| | Development | Staging | Production |
|---|---|---|---|
| What it's for | Building and testing changes | Trying a change on real hosting before visitors see it | The live site |
| Address | http://127.0.0.1:8000 | `https://calajuan-staging.onrender.com` | https://calajuan.onrender.com |
| Code | Any branch on this computer | The `staging` branch | The `main` branch |
| Settings | `.env` | Render > calajuan-staging > Environment | `.env.production`, and Render > calajuan > Environment |
| Database | Local PostgreSQL `calajuan` | Its own Supabase project (`calajuan-staging`) | The live Supabase project |
| Data | Sample data (seeders) | Sample data, seeded on its first start | Real accounts and places |
| Photos and permits | `storage/app` on this computer | The staging project's buckets | The live project's buckets |
| Emails | Written to `storage/logs/laravel.log` | Written to Render's log, never sent | Sent through Brevo |
| Demo accounts' password | `password` | `SEED_PASSWORD` (only on Render) | Strong passwords, kept by the team |
| Shown on every page | | A yellow "Staging" bar; hidden from search engines | |

Staging never touches live data: it has its own database, its own storage and no
real email. The same migrations run everywhere, so staging also proves a migration
works on Supabase before production runs it.

## Moving a change through

```
feature branch ──► tests pass on this computer ──► merge into staging ──► check calajuan-staging
                                                                         │
                                                      looks right ──► merge staging into main ──► live
```

```bash
php artisan test                      # 1. on this computer
git checkout staging && git merge my-change && git push origin staging   # 2. staging redeploys
# 3. open calajuan-staging.onrender.com and try the change
git checkout main && git merge staging && git push origin main           # 4. the live site redeploys
```

Each push makes Render build and start that service; the start script runs the new
migrations (and on an empty staging database, the seeders).

## Setting up staging (once)

1. **Supabase:** New project, named `calajuan-staging`, region Southeast Asia (Singapore).
   From it, note: the session pooler host, the `postgres.<ref>` user and the database
   password (**Connect**), the project URL, and an S3 access key and secret
   (**Project Settings > Storage > S3 access keys**). The buckets are created by the
   migrations on the first start.
2. **Git:** a `staging` branch on GitHub (made from `main`).
3. **Render:** the Blueprint (`render.yaml`) now lists `calajuan-staging`. In Render, open the
   Blueprint and sync it; Render asks for the staging values:

   | Key | Value |
   |---|---|
   | `APP_KEY` | A new key: `php artisan key:generate --show` |
   | `APP_URL` | `https://calajuan-staging.onrender.com` |
   | `DB_HOST`, `DB_USERNAME`, `DB_PASSWORD` | From the **staging** Supabase project |
   | `SUPABASE_URL`, `SUPABASE_S3_KEY`, `SUPABASE_S3_SECRET` | From the **staging** Supabase project |
   | `SEED_PASSWORD` | A password for the staging demo accounts (`admin@calajuan.test` and the others) |
   | `TOMTOM_API_KEY` | The same as production |

4. Open the staging address. The first start creates the tables and buckets and the sample
   places; log in as `admin@calajuan.test` with the `SEED_PASSWORD`.

Both services are on Render's free plan: each sleeps after 15 minutes without visits.
