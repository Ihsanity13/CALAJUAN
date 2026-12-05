<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // SAVED PLACES become two lists, with a private note on each:
    //   visited_at null = "Want to go"; set = "Been there" (and since when)
    //   note = the visitor's own note ("go on a weekday"); only they see it
    public function up(): void
    {
        Schema::table('favorites', function (Blueprint $table) {
            $table->timestamp('visited_at')->nullable()->after('destination_id');
            $table->string('note', 500)->nullable()->after('visited_at');
        });
    }

    public function down(): void
    {
        Schema::table('favorites', function (Blueprint $table) {
            $table->dropColumn(['visited_at', 'note']);
        });
    }
};
