<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Results that runners of a virtual race send in themselves. One per runner:
     * sending again after a rejection replaces the earlier one.
     */
    public function up(): void
    {
        Schema::create('race_result_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_attendee_id')->unique()->constrained('event_attendees')->cascadeOnDelete();
            $table->foreignId('activity_log_id')->nullable()->constrained('activity_logs')->nullOnDelete();
            $table->string('source', 20); // activity|manual
            $table->string('activity_type', 20);
            $table->decimal('distance_meters', 12, 2);
            $table->unsignedInteger('duration_seconds');
            $table->timestamp('performed_at');
            $table->string('photo_path')->nullable();
            $table->string('status', 20)->default('pending'); // pending|approved|rejected
            $table->string('review_note', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_result_submissions');
    }
};
