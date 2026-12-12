<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('race_sessions', function (Blueprint $table): void {
            $table->uuid('run_key')->nullable()->unique();
        });

        Schema::table('event_attendees', function (Blueprint $table): void {
            $table->unsignedBigInteger('recorded_time_ms')->nullable();
        });

        Schema::create('race_finish_captures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('race_session_id')->constrained()->cascadeOnDelete();
            $table->uuid('run_key');
            $table->uuid('operation_id');
            $table->unsignedBigInteger('elapsed_ms');
            $table->unsignedBigInteger('original_attendee_id')->nullable();
            $table->foreignId('attendee_id')->nullable()->constrained('event_attendees')->nullOnDelete();
            $table->timestamps();

            $table->unique(['run_key', 'operation_id']);
            $table->unique(['run_key', 'attendee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_finish_captures');

        Schema::table('event_attendees', function (Blueprint $table): void {
            $table->dropColumn('recorded_time_ms');
        });

        Schema::table('race_sessions', function (Blueprint $table): void {
            $table->dropUnique(['run_key']);
            $table->dropColumn('run_key');
        });
    }
};
