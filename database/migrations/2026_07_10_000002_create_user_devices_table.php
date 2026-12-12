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
        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('device_id', 255)->nullable(); // stable per-device UUID from app
            $table->string('device_name', 191)->nullable(); // e.g. "iPhone 15", "Chrome / Win"
            $table->string('jti', 255)->nullable(); // JWT id; links token to this revocable row
            $table->string('refresh_token_hash', 255)->nullable(); // HASHED long-lived refresh token; never store plaintext
            $table->string('fcm_token', 512)->nullable(); // push notifications
            $table->timestamp('last_active_at')->nullable();
            $table->timestamp('expires_at')->nullable(); // REFRESH expiry = 60 days
            $table->timestamp('revoked_at')->nullable(); // non-null = session killed

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['user_id', 'device_id']); // one row per physical device
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_devices');
    }
};
