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
        Schema::create('users', function (Blueprint $table) {
            $table->id();

            $table->string('first_name', 100);
            $table->string('last_name', 100)->nullable();
            $table->string('username', 60)->unique()->nullable();
            $table->string('email', 191)->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password', 255);
            $table->string('avatar_url', 512)->nullable();
            $table->string('phone_number', 20)->nullable();
            $table->string('gender', 20)->nullable(); // female|male|other|prefer_not_say
            $table->integer('daily_step_goal')->default(0);
            $table->decimal('target_weight', 5, 2)->nullable()->comment('User target weight');
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 10, 8)->nullable();
            $table->string('location')->nullable();
            $table->string('country', 100)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->boolean('is_profile_selected')->default(false); // onboarding flag: Spatie role picked?
            $table->integer('points_balance')->default(0); // spendable
            $table->integer('lifetime_points')->default(0); // drives tier
            $table->json('notification_prefs')->nullable();

            // status  active , inactive, deleted, blocked
            $table->string('status', 20)->default('active');

            // Systems Timestamps
            $table->rememberToken();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->softDeletes();
        });

        // Schema::create('password_reset_tokens', function (Blueprint $table) {
        //     $table->string('email')->primary();
        //     $table->string('token');
        //     $table->timestamp('created_at')->nullable();
        // });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        // Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
