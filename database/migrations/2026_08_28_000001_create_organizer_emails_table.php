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
        Schema::create('organizer_emails', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('events')->nullOnDelete();
            $table->string('audience_type', 40); // 'all_participants' | 'specific_event'
            $table->string('audience_title', 255); // e.g. "SK City Run Participants" or "All Participants"
            $table->string('subject', 255);
            $table->text('message');
            $table->unsignedInteger('recipient_count')->default(0);
            $table->string('status', 30)->default('sent'); // 'sent', 'queued', 'failed'
            $table->json('recipients_data')->nullable(); // snapshot of recipient emails / names
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('organizer_emails');
    }
};
