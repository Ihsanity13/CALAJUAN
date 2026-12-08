<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// CONFIRM YOUR EMAIL arrived after people had already signed up. Their accounts
// count as confirmed (on the day they signed up), so nobody who could save places
// yesterday is suddenly asked to confirm. New sign-ups and changed emails do confirm.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => DB::raw('coalesce(created_at, now())')]);
    }

    // Nothing to undo: there's no telling these accounts apart from ones confirmed by link.
    public function down(): void
    {
    }
};
