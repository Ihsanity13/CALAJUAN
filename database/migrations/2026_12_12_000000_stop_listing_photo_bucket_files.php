<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Removes the "Public can view Calajuan photos" policy on storage.objects.
//
// The calajuan-photos bucket is PUBLIC, so every photo already opens from its public
// link (…/storage/v1/object/public/calajuan-photos/…) without any policy. The policy
// added nothing for the website, but it let anyone holding the public anon key LIST
// every file in the bucket (Supabase warns: "Clients can list all files in this bucket").
//
// After this, the anon key can open a photo only if it already knows the link, and
// can't list the bucket. Our app is not affected: it uploads, deletes and lists with
// its own S3 keys, which RLS does not limit.
//
// Only on Supabase; a local PostgreSQL has no storage schema, so nothing happens there.
return new class extends Migration
{
    public function up(): void
    {
        if ($this->onSupabase()) {
            DB::statement('drop policy if exists "Public can view Calajuan photos" on storage.objects');
        }
    }

    public function down(): void
    {
        if ($this->onSupabase()) {
            DB::statement('drop policy if exists "Public can view Calajuan photos" on storage.objects');
            DB::statement(<<<'SQL'
                create policy "Public can view Calajuan photos" on storage.objects
                    for select to anon, authenticated
                    using (bucket_id = 'calajuan-photos')
                SQL);
        }
    }

    private function onSupabase(): bool
    {
        return DB::getDriverName() === 'pgsql'
            && (bool) DB::selectOne("select exists (select 1 from pg_roles where rolname = 'anon') as yes")->yes
            && (bool) DB::selectOne("select to_regclass('storage.objects') is not null as yes")->yes;
    }
};
