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
        Schema::create('challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained('clubs')->cascadeOnDelete();
            $table->string('slug', 255)->nullable()->unique();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->string('goal_type', 20)->nullable(); // 'steps', 'distance', 'swimming'
            $table->decimal('goal_value', 12, 2)->nullable();
            $table->string('thumbnail_url', 512)->nullable();
            $table->dateTime('start_date')->nullable();
            $table->dateTime('end_date')->nullable();   

            // status  active , inactive, deleted, blocked
            $table->string('status', 20)->default('active');

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('challenges');
    }
};
