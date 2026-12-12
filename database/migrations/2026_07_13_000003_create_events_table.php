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
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('title', 191);
            $table->string('slug')->nullable()->unique();
            $table->text('description')->nullable();
            $table->json('sections')->nullable()->comment('Dynamic sections with title, description, and image');
            $table->string('type', 20); // physical|online|hybrid
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->unsignedInteger('distance_meters')->nullable();
            $table->dateTime('start_date');
            $table->dateTime('end_date');
            $table->string('location_name', 191)->nullable();
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 10, 8)->nullable();
            $table->string('cover_url', 512)->nullable();
            $table->boolean('auto_assign_race_bib')->default(false);
            $table->string('status', 20)->default('draft'); // draft|publish|ongoing|completed            
            $table->boolean('is_featured')->default(false);
            $table->string('visibility', 20)->default('public'); // public|private
            $table->json('required_attendee_info')->nullable();
            $table->integer('reminder')->nullable();
            $table->boolean('has_recurrence')->default(false);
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
        Schema::dropIfExists('events');
    }
};
