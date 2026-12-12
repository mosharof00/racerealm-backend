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
        Schema::create('event_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('name', 191);
            $table->decimal('price', 12, 2)->default(0.00);
            $table->integer('quantity')->default(0);
            $table->boolean('is_free')->default(false);
            $table->boolean('is_access_open')->default(false);
            $table->boolean('access_code_enabled')->default(false);
            $table->string('access_code', 60)->nullable();
            $table->integer('min_per_user')->default(1);
            $table->integer('max_per_user')->default(10);
            $table->integer('sold_count')->default(0);
            $table->integer('points_awarded')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('event_tickets');
    }
};
