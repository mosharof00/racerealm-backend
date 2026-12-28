<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            // [{"name": "17 & Under", "min_age": null, "max_age": 17}, ...]
            $table->json('race_categories')->nullable();
            $table->unsignedTinyInteger('category_exclude_top')->default(0);
        });

        Schema::table('event_attendees', function (Blueprint $table): void {
            // Set only when the organizer picks a category by hand; otherwise it follows age.
            $table->string('race_category', 60)->nullable();
        });

        Schema::table('race_sessions', function (Blueprint $table): void {
            $table->bigInteger('clock_adjustment_ms')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn(['race_categories', 'category_exclude_top']));
        Schema::table('event_attendees', fn (Blueprint $table) => $table->dropColumn('race_category'));
        Schema::table('race_sessions', fn (Blueprint $table) => $table->dropColumn('clock_adjustment_ms'));
    }
};
