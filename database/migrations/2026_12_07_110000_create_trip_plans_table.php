<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// SAVED TRIP PLANS: what a visitor chose in the trip planner, to plan again later
// with the hours, prices and roads of that day. Not the plan's times and costs.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_plans', function (Blueprint $table) {
            $table->id();
            // Deleting the account deletes its plans
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80)->nullable();         // null: named from the day and stops
            $table->json('place_ids');                      // the stops, in order
            $table->date('starts_on');
            $table->string('starts_at', 5);                 // "10:00"
            $table->unsignedSmallInteger('length_minutes'); // time they have
            $table->unsignedInteger('budget')->nullable();  // pesos for everyone; null = no limit
            $table->unsignedTinyInteger('people');
            $table->string('transport', 20);                // tricycle, car, walk
            $table->timestamps();

            $table->index(['user_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_plans');
    }
};
