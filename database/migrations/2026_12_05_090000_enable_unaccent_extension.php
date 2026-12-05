<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // UNACCENT: a PostgreSQL extension that removes accents from text:
    // unaccent('Café') = 'Cafe', unaccent('Niño') = 'Nino'.
    // The places search uses it, so typing "cafe" also finds "Café".
    // It's a "trusted" extension, so the database owner can turn it on
    // without being a superuser (PostgreSQL 13+).
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');
    }

    public function down(): void
    {
        DB::statement('DROP EXTENSION IF EXISTS unaccent');
    }
};
