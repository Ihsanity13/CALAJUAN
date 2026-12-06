<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// TRIP DETAILS, for the trip planner: what one person usually spends there
// (a peso range) and how long a visit usually takes. All optional; when they're
// empty the planner uses defaults by type (App\Services\VisitEstimate).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('destinations', function (Blueprint $table) {
            $table->unsignedInteger('spend_min')->nullable()->after('price_note');
            $table->unsignedInteger('spend_max')->nullable()->after('spend_min');
            $table->unsignedSmallInteger('visit_minutes')->nullable()->after('spend_max');
        });
    }

    public function down(): void
    {
        Schema::table('destinations', function (Blueprint $table) {
            $table->dropColumn(['spend_min', 'spend_max', 'visit_minutes']);
        });
    }
};
