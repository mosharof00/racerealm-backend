<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('badges', function (Blueprint $table) {
            $table->id();
            $table->string('title', 191);
            $table->string('icon', 512)->nullable();
            $table->text('description')->nullable();
            $table->integer('sort_number')->default(0);
            $table->string('trigger_rule', 60)->nullable(); // e.g., 'first_event', 'speed_demon', 'distance_100_miles', 'runs_100'
            $table->json('condition')->nullable();
            $table->string('status', 20)->default('active'); // active, inactive
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('badges');
    }
};
