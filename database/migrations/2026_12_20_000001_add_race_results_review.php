<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('race_sessions', function (Blueprint $table): void {
            $table->unsignedInteger('results_revision')->nullable();
            $table->timestamp('results_published_at')->nullable();
            $table->json('published_results')->nullable();
        });

        Schema::table('race_finish_captures', function (Blueprint $table): void {
            $table->timestamp('reviewed_at')->nullable();
        });

        Schema::create('race_result_edits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('race_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('operation_id');
            $table->string('action', 24);
            $table->string('reason', 300)->nullable();
            $table->json('payload');
            $table->json('before');
            $table->json('after');
            $table->timestamp('created_at');
            $table->unique(['race_session_id', 'operation_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_result_edits');

        Schema::table('race_finish_captures', function (Blueprint $table): void {
            $table->dropColumn('reviewed_at');
        });

        Schema::table('race_sessions', function (Blueprint $table): void {
            $table->dropColumn(['results_revision', 'results_published_at', 'published_results']);
        });
    }
};
