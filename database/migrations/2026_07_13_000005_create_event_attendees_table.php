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
        Schema::create('event_attendees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('event_ticket_id')->nullable()->constrained('event_tickets')->nullOnDelete();
            $table->string('bib_number', 40)->nullable();
            $table->string('race_status', 20)->default('registered'); // registered|dns|dnf|finished
            $table->integer('recorded_time')->nullable(); // in seconds
            $table->json('attendee_data')->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['event_id', 'user_id']);
            $table->unique(['event_id', 'bib_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('event_attendees');
    }
};
