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
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 191);
            $table->string('slug')->nullable()->unique();
            $table->string('email', 191);
            $table->string('phone', 40)->nullable();
            $table->string('website', 255)->nullable();
            $table->text('description')->nullable();
            $table->string('logo_url', 512)->nullable();
            $table->string('banner_url', 512)->nullable();
            $table->string('status', 20)->default('pending'); // pending|active|suspended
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
        Schema::dropIfExists('organizations');
    }
};
