<?php

namespace App\Console\Commands;

use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

// COPY THIS COMPUTER'S DATA TO SUPABASE (production).
//
//     php artisan calajuan:copy-to-supabase
//
// 1. Backs up the local database (pg_dump, like database/scripts/backup.bat)
// 2. Restores that backup into the Supabase database from .env.production
// 3. Runs any migrations Supabase doesn't have yet (row level security, buckets)
// 4. Uploads the photos, avatars and permits to the Supabase Storage buckets
// 5. Compares the row counts of both databases, to prove the restore
//
// The local database is only read. Passwords come from .env and .env.production
// and are passed to the PostgreSQL tools privately; they're never printed.
class CopyToSupabase extends Command
{
    protected $signature = 'calajuan:copy-to-supabase
                            {--replace : Supabase already has tables: delete them first and copy again}
                            {--files-only : Only upload the files}';

    protected $description = "Copy the local database and uploads to Supabase (.env.production)";

    // The tables worth checking after the restore
    private const COUNTED = ['users', 'categories', 'interests', 'destinations', 'destination_images',
        'destination_hours', 'reviews', 'favorites', 'trip_plans', 'owner_verifications', 'migrations'];

    public function handle(): int
    {
        $file = base_path('.env.production');
        if (! is_file($file)) {
            $this->error('No .env.production yet: copy .env.production.example to .env.production and fill it in.');

            return self::FAILURE;
        }
        $prod = Dotenv::parse(file_get_contents($file));

        foreach (['DB_HOST', 'DB_USERNAME', 'DB_PASSWORD', 'SUPABASE_URL', 'SUPABASE_S3_KEY', 'SUPABASE_S3_SECRET'] as $key) {
            if (empty($prod[$key])) {
                $this->error("{$key} is empty in .env.production.");

                return self::FAILURE;
            }
        }

        $local = config('database.connections.pgsql');
        $target = [
            'host' => $prod['DB_HOST'],
            'port' => $prod['DB_PORT'] ?? '5432',
            'database' => $prod['DB_DATABASE'] ?? 'postgres',
            'username' => $prod['DB_USERNAME'],
            'password' => $prod['DB_PASSWORD'],
        ];

        $this->line("From: {$local['database']} on {$local['host']} (only read)");
        $this->line("To:   {$target['database']} on {$target['host']}");

        if (! $this->option('files-only') && ! $this->copyDatabase($local, $target)) {
            return self::FAILURE;
        }

        $this->copyFiles($prod);

        return self::SUCCESS;
    }

    private function copyDatabase(array $local, array $target): bool
    {
        $bin = rtrim(env('PG_BIN', 'C:\Program Files\PostgreSQL\18\bin'), '\\/');

        $hasTables = $this->psql($bin, $target, "select count(*) from pg_tables where schemaname = 'public'");
        if ($hasTables === null) {
            $this->error("Can't connect to Supabase. Check DB_HOST, DB_USERNAME and DB_PASSWORD in .env.production.");

            return false;
        }

        if ((int) $hasTables > 0) {
            if (! $this->option('replace')) {
                $this->error("Supabase already has {$hasTables} tables. Run again with --replace to delete them and copy again.");

                return false;
            }
            if (! $this->confirm('Delete every table in the Supabase database and copy the local data again?')) {
                return false;
            }
            $this->psql($bin, $target, "do \$\$ declare t text; begin for t in select tablename from pg_tables where schemaname = 'public' loop execute format('drop table if exists public.%I cascade', t); end loop; end \$\$");
        }

        // 1. Back up the local database
        $dir = base_path('database/scripts/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $backup = $dir . DIRECTORY_SEPARATOR . 'calajuan_' . now()->format('Ymd_His') . '.backup';

        $this->info('1/4 Backing up the local database...');
        $dump = Process::env(['PGPASSWORD' => $local['password']])->timeout(600)->run([
            "{$bin}/pg_dump", '-h', $local['host'], '-p', (string) $local['port'], '-U', $local['username'],
            '--schema=public', '--no-owner', '--no-privileges', '-F', 'c', '-f', $backup, $local['database'],
        ]);
        if ($dump->failed()) {
            $this->error('Backup failed: ' . trim($dump->errorOutput()));

            return false;
        }
        $this->line('    Saved ' . basename($backup) . ' (' . round(filesize($backup) / 1024) . ' KB)');

        // 2. Restore it into Supabase
        $this->info('2/4 Restoring it into Supabase...');
        $restore = Process::env(['PGPASSWORD' => $target['password'], 'PGSSLMODE' => 'require'])->timeout(1200)->run([
            "{$bin}/pg_restore", '-h', $target['host'], '-p', (string) $target['port'], '-U', $target['username'],
            '-d', $target['database'], '--no-owner', '--no-privileges', '--single-transaction', $backup,
        ]);
        if ($restore->failed()) {
            $this->error('Restore failed: ' . trim($restore->errorOutput()));

            return false;
        }

        // 3. Migrations Supabase doesn't have yet
        $this->info('3/4 Running new migrations on Supabase...');
        $migrate = Process::path(base_path())->timeout(600)->run(['php', 'artisan', 'migrate', '--env=production', '--force']);
        $this->line('    ' . trim($migrate->output() ?: $migrate->errorOutput()));
        if ($migrate->failed()) {
            return false;
        }

        // 5 (here, while both are reachable). The restore is proven when the counts match.
        $this->info('Row counts, local vs Supabase:');
        $rows = [];
        $same = true;
        foreach (self::COUNTED as $table) {
            $a = $this->psql($bin, $local + ['ssl' => false], "select count(*) from public.\"{$table}\"");
            $b = $this->psql($bin, $target, "select count(*) from public.\"{$table}\"");
            // migrations: Supabase has the new ones on top
            $ok = $table === 'migrations' ? (int) $b >= (int) $a : $a === $b;
            $same = $same && $ok;
            $rows[] = [$table, $a ?? '?', $b ?? '?', $ok ? 'same' : 'DIFFERENT'];
        }
        $this->table(['Table', 'Local', 'Supabase', ''], $rows);
        $same ? $this->info('All counts match.') : $this->warn('Some counts differ: see the table above.');

        return $same;
    }

    private function copyFiles(array $prod): void
    {
        $this->info('4/4 Uploading files to Supabase Storage...');
        $base = rtrim($prod['SUPABASE_URL'], '/');
        $bucketDisk = fn (string $bucket) => Storage::build([
            'driver' => 's3',
            'key' => $prod['SUPABASE_S3_KEY'],
            'secret' => $prod['SUPABASE_S3_SECRET'],
            'region' => $prod['SUPABASE_S3_REGION'] ?? 'ap-southeast-1',
            'bucket' => $bucket,
            'endpoint' => $base . '/storage/v1/s3',
            'use_path_style_endpoint' => true,
            'throw' => true,
        ]);

        $this->upload(Storage::disk('public'), $bucketDisk($prod['SUPABASE_PHOTOS_BUCKET'] ?? 'calajuan-photos'), 'photos');
        $this->upload(Storage::disk('local'), $bucketDisk($prod['SUPABASE_DOCUMENTS_BUCKET'] ?? 'calajuan-documents'), 'permits', 'owner-documents');
    }

    private function upload(Filesystem $from, Filesystem $to, string $label, ?string $folder = null): void
    {
        $files = array_values(array_filter($from->allFiles($folder ?? ''), fn ($f) => ! str_starts_with(basename($f), '.')));
        foreach ($files as $path) {
            $to->put($path, $from->get($path));
        }
        $this->line('    ' . count($files) . " {$label} uploaded");
    }

    // One value from a query, or null when the database can't be reached
    private function psql(string $bin, array $db, string $sql): ?string
    {
        $result = Process::env([
            'PGPASSWORD' => $db['password'],
            'PGSSLMODE' => ($db['ssl'] ?? true) ? 'require' : 'prefer',
        ])->timeout(120)->run([
            "{$bin}/psql", '-h', $db['host'], '-p', (string) $db['port'], '-U', $db['username'],
            '-d', $db['database'], '-tAc', $sql,
        ]);

        return $result->successful() ? trim($result->output()) : null;
    }
}
