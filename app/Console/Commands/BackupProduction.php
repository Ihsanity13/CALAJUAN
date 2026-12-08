<?php

namespace App\Console\Commands;

use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

// BACK UP THE LIVE DATABASE AND PROVE THE BACKUP RESTORES.
//
//     php artisan calajuan:backup-production
//
// 1. Backs up the Supabase database from .env.production (pg_dump, custom format)
//    into database/scripts/backups/ (git-ignored)
// 2. Restores that file into a throwaway database on this computer
//    (calajuan_restore_check), in one transaction
// 3. Compares the row count of every table in both: the restore is proven when they match
// 4. Deletes the throwaway database (--keep leaves it, to look around in)
//
// Supabase is only read. Passwords come from .env and .env.production and are passed
// to the PostgreSQL tools privately; they're never printed.
class BackupProduction extends Command
{
    protected $signature = 'calajuan:backup-production
                            {--keep : Keep the restored copy (calajuan_restore_check) afterwards}';

    protected $description = 'Back up the Supabase database and prove the backup restores';

    private const CHECK_DB = 'calajuan_restore_check';

    public function handle(): int
    {
        $file = base_path('.env.production');
        if (! is_file($file)) {
            $this->error('No .env.production yet: copy .env.production.example to .env.production and fill it in.');

            return self::FAILURE;
        }
        $prod = Dotenv::parse(file_get_contents($file));
        foreach (['DB_HOST', 'DB_USERNAME', 'DB_PASSWORD'] as $key) {
            if (empty($prod[$key])) {
                $this->error("{$key} is empty in .env.production.");

                return self::FAILURE;
            }
        }

        $live = [
            'host' => $prod['DB_HOST'],
            'port' => $prod['DB_PORT'] ?? '5432',
            'database' => $prod['DB_DATABASE'] ?? 'postgres',
            'username' => $prod['DB_USERNAME'],
            'password' => $prod['DB_PASSWORD'],
            'ssl' => true,
        ];
        $local = config('database.connections.pgsql');
        $check = [
            'host' => $local['host'],
            'port' => $local['port'],
            'database' => self::CHECK_DB,
            'username' => $local['username'],
            'password' => $local['password'],
            'ssl' => false,
        ];
        $bin = rtrim(env('PG_BIN', 'C:\Program Files\PostgreSQL\18\bin'), '\\/');

        $this->line("Backing up: {$live['database']} on {$live['host']} (only read)");

        // 1. The backup
        $dir = base_path('database/scripts/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $backup = $dir . DIRECTORY_SEPARATOR . 'production_' . now()->format('Ymd_His') . '.backup';

        $this->info('1/3 Backing up the live database...');
        // Supabase's pooler sometimes drops a connection: up to 3 tries
        for ($try = 1; $try <= 3; $try++) {
            $dump = Process::env(['PGPASSWORD' => $live['password'], 'PGSSLMODE' => 'require'])->timeout(600)->run([
                "{$bin}/pg_dump", '-h', $live['host'], '-p', (string) $live['port'], '-U', $live['username'],
                '--schema=public', '--no-owner', '--no-privileges', '-F', 'c', '-f', $backup, $live['database'],
            ]);
            if ($dump->successful()) {
                break;
            }
            if ($try < 3) {
                $this->warn("    The connection dropped; trying again ({$try}/3)...");
                sleep(5);
            }
        }
        if ($dump->failed()) {
            @unlink($backup);
            $this->error('Backup failed: ' . trim($dump->errorOutput()));

            return self::FAILURE;
        }
        $this->line('    Saved database/scripts/backups/' . basename($backup) . ' (' . round(filesize($backup) / 1024) . ' KB)');

        // 2. Restore it into a fresh throwaway database
        $this->info('2/3 Restoring it into a throwaway database (' . self::CHECK_DB . ')...');
        $admin = ['database' => 'postgres'] + $check;
        if ($this->psql($bin, $admin, 'drop database if exists ' . self::CHECK_DB) === null
            || $this->psql($bin, $admin, 'create database ' . self::CHECK_DB) === null) {
            $this->error("Couldn't create the throwaway database. Check the DB_ settings in .env.");

            return self::FAILURE;
        }

        // A new database already has the "public" schema. The row level security policies
        // name Supabase's own roles (anon, authenticated), which only exist on Supabase,
        // so they stay in the backup but are left out of this check.
        $contents = Process::run(["{$bin}/pg_restore", '-l', $backup]);
        if ($contents->failed() || trim($contents->output()) === '') {
            $this->error("Couldn't read the backup's contents: " . trim($contents->errorOutput()));

            return self::FAILURE;
        }
        $lines = collect(preg_split('/\R/', $contents->output()));
        $policies = $lines->filter(fn ($line) => str_contains($line, ' POLICY '))->count();
        $steps = $lines->reject(fn ($line) => preg_match('/(SCHEMA - public|COMMENT - SCHEMA public| POLICY )/', $line));
        $list = $backup . '.list';
        file_put_contents($list, $steps->implode(PHP_EOL));

        // Supabase also tags each column with its own setting (pg_attver), which plain
        // PostgreSQL rejects. The backup is turned into SQL, those lines are skipped,
        // and the rest runs in one transaction that stops at the first error.
        $sql = $backup . '.sql';
        $toSql = Process::timeout(600)->run([
            "{$bin}/pg_restore", '--no-owner', '--no-privileges', '-L', $list, '-f', $sql, $backup,
        ]);
        @unlink($list);
        if ($toSql->failed()) {
            $this->error("Couldn't read the backup: " . trim($toSql->errorOutput()));
            $this->dropCheck($bin, $admin);

            return self::FAILURE;
        }
        $kept = array_filter(file($sql), fn ($line) => ! preg_match('/ALTER COLUMN .+ SET \(pg_attver=/', $line));
        file_put_contents($sql, implode('', $kept));

        $restore = Process::env(['PGPASSWORD' => $check['password']])->timeout(1200)->run([
            "{$bin}/psql", '-h', $check['host'], '-p', (string) $check['port'], '-U', $check['username'],
            '-d', self::CHECK_DB, '-q', '-v', 'ON_ERROR_STOP=1', '--single-transaction', '-f', $sql,
        ]);
        @unlink($sql);
        if ($restore->failed()) {
            $this->error('Restore failed: ' . trim($restore->errorOutput()));
            $this->dropCheck($bin, $admin);

            return self::FAILURE;
        }
        $this->line("    Restored. ({$policies} row level security policies are in the backup; they need Supabase's roles, so they're restored on Supabase only.)");

        // 3. Every table, live vs restored
        $this->info('3/3 Comparing row counts, live vs restored:');
        $tables = $this->psql($bin, $check, "select string_agg(tablename, ',' order by tablename) from pg_tables where schemaname = 'public'");
        $rows = [];
        $same = true;
        foreach (array_filter(explode(',', (string) $tables)) as $table) {
            $a = $this->psql($bin, $live, "select count(*) from public.\"{$table}\"");
            $b = $this->psql($bin, $check, "select count(*) from public.\"{$table}\"");
            $ok = $a !== null && $a === $b;
            $same = $same && $ok;
            $rows[] = [$table, $a ?? '?', $b ?? '?', $ok ? 'same' : 'DIFFERENT'];
        }
        $this->table(['Table', 'Live', 'Restored', ''], $rows);

        if ($this->option('keep')) {
            $this->line('    Kept ' . self::CHECK_DB . ' to look around in. Delete it when done: drop database ' . self::CHECK_DB . ';');
        } else {
            $this->dropCheck($bin, $admin);
            $this->line('    Deleted the throwaway database.');
        }

        if (! $same) {
            // Someone may have saved or reviewed something between the backup and the count
            $this->warn(count($rows) . ' tables checked; some counts differ. If the site was in use, run it again.');

            return self::FAILURE;
        }
        $this->info(count($rows) . ' tables checked: every count matches. The backup restores.');

        return self::SUCCESS;
    }

    private function dropCheck(string $bin, array $admin): void
    {
        $this->psql($bin, $admin, 'drop database if exists ' . self::CHECK_DB . ' with (force)');
    }

    // One value from a query, or null when it fails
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
