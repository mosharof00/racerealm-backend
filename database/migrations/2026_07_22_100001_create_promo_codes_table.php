<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('name', 191);
            $table->string('code', 50)->unique();
            $table->string('slug', 191)->nullable()->unique();
            $table->string('discount_type', 20)->default('percentage'); // percentage|fixed
            $table->decimal('discount_value', 12, 2);
            $table->integer('max_uses')->nullable();
            $table->integer('used_count')->default(0);
            $table->dateTime('start_date')->nullable();
            $table->dateTime('end_date')->nullable();
            $table->string('apply_to', 20)->default('all'); // single|multiple|all
            $table->string('status', 20)->default('active'); // active|inactive|expired
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->softDeletes();
        });

        Schema::create('event_promo_code', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promo_code_id')->constrained('promo_codes')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->unique(['promo_code_id', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_promo_code');
        Schema::dropIfExists('promo_codes');
    }
};
