<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // VISITOR PREFERENCES, rebuilt for the recommendation feature.
    // The old user_preferences table only linked users to place types, and was never used.
    // A visitor's preferences are now:
    //   - interests they enjoy (Nature, Food...)      -> interest_user   (many-to-many)
    //   - place types they like (Café, Resort...)     -> category_user   (many-to-many)
    //   - their budget and how far they'd travel      -> user_preferences (one row per visitor)
    // A user_preferences row also means "this visitor has set their preferences".
    public function up(): void
    {
        Schema::dropIfExists('user_preferences');

        Schema::create('user_preferences', function (Blueprint $table) {
            $table->id();
            // unique: one row per visitor
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            // the highest price level they're fine with (Destination::PRICE_LEVELS); null = any price
            $table->unsignedSmallInteger('max_price_level')->nullable();
            // how far from where they are, in km; null = any distance
            $table->unsignedSmallInteger('max_distance_km')->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE user_preferences ADD CONSTRAINT user_preferences_price_level_range CHECK (max_price_level BETWEEN 0 AND 3)');
        DB::statement('ALTER TABLE user_preferences ADD CONSTRAINT user_preferences_distance_positive CHECK (max_distance_km > 0)');

        Schema::create('interest_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('interest_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'interest_id']);
        });

        Schema::create('category_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'category_id']);
        });
    }

    // Back to the old shape (the old table was empty, so nothing is lost going back)
    public function down(): void
    {
        Schema::dropIfExists('category_user');
        Schema::dropIfExists('interest_user');
        Schema::dropIfExists('user_preferences');

        Schema::create('user_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'category_id']);
        });
    }
};
