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
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('activity_type', 20);
            $table->decimal('distance_meters', 10, 2)->default(0.00);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->unsignedInteger('calories_burned')->default(0);
            $table->unsignedInteger('steps')->default(0);
            $table->timestamp('start_time')->nullable();
            $table->timestamp('end_time')->nullable();
            $table->string('start_location', 255)->nullable();
            $table->string('end_location', 255)->nullable();
            $table->json('route_geometry')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'start_time']);
            $table->index(['user_id', 'activity_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
