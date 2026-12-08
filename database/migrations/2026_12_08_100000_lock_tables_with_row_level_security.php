<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// ROW LEVEL SECURITY (RLS) and the Supabase Storage buckets.
//
// Who can reach the database:
// - Laravel connects as the tables' owner (postgres). Owners aren't held back by RLS,
//   so the app works as before; its own rules (middleware, policies, owner checks)
//   decide who may do what.
// - On Supabase, every table is also reachable through Supabase's own web API
//   (PostgREST) with the public "anon" key. Without RLS anyone holding that key could
//   read users' emails and password hashes, or change places. With RLS on and no
//   policy, the answer is "no rows"; the few policies below open only what the public
//   site shows anyway: categories, interests and approved places with their photos.
//
// On a plain local PostgreSQL there are no "anon"/"authenticated" roles: RLS is still
// switched on (so both databases match), but the policies and buckets are skipped.
return new class extends Migration
{
    // Readable by anyone through Supabase's API: what the public site already shows
    private const PUBLIC_READ = [
        'categories' => 'true',
        'interests' => 'true',
        'destinations' => "status = 'approved'",
        'destination_images' => "exists (select 1 from destinations d where d.id = destination_id and d.status = 'approved')",
        'destination_interest' => "exists (select 1 from destinations d where d.id = destination_id and d.status = 'approved')",
        'destination_hours' => "exists (select 1 from destinations d where d.id = destination_id and d.status = 'approved')",
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->tables() as $table) {
            DB::statement("alter table public.\"{$table}\" enable row level security");
        }

        if (! $this->onSupabase()) {
            return;
        }

        foreach (self::PUBLIC_READ as $table => $rule) {
            DB::statement("drop policy if exists \"Public can view\" on public.\"{$table}\"");
            DB::statement("create policy \"Public can view\" on public.\"{$table}\" for select to anon, authenticated using ({$rule})");
        }

        $this->buckets();
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if ($this->onSupabase()) {
            foreach (array_keys(self::PUBLIC_READ) as $table) {
                DB::statement("drop policy if exists \"Public can view\" on public.\"{$table}\"");
            }
            DB::statement('drop policy if exists "Public can view Calajuan photos" on storage.objects');
        }

        foreach ($this->tables() as $table) {
            DB::statement("alter table public.\"{$table}\" disable row level security");
        }
    }

    /** @return list<string> every table of the app */
    private function tables(): array
    {
        return array_column(DB::select("select tablename from pg_tables where schemaname = 'public'"), 'tablename');
    }

    private function onSupabase(): bool
    {
        return (bool) DB::selectOne("select exists (select 1 from pg_roles where rolname = 'anon') as yes")->yes
            && (bool) DB::selectOne("select to_regclass('storage.buckets') is not null as yes")->yes;
    }

    // Two buckets: photos are public to view (place pages show them to everyone);
    // permits are private (only the app, with its S3 keys, reads them for admins).
    // No insert/update/delete policies: only the app's S3 keys can upload or delete.
    private function buckets(): void
    {
        DB::statement(<<<'SQL'
            insert into storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
            values
                ('calajuan-photos', 'calajuan-photos', true, 4194304,
                 array['image/jpeg', 'image/png', 'image/webp']),
                ('calajuan-documents', 'calajuan-documents', false, 5242880,
                 array['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
            on conflict (id) do update set
                public = excluded.public,
                file_size_limit = excluded.file_size_limit,
                allowed_mime_types = excluded.allowed_mime_types
            SQL);

        DB::statement('drop policy if exists "Public can view Calajuan photos" on storage.objects');
        DB::statement(<<<'SQL'
            create policy "Public can view Calajuan photos" on storage.objects
                for select to anon, authenticated
                using (bucket_id = 'calajuan-photos')
            SQL);
    }
};
