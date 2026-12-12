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
        if (! Schema::hasTable('shop_promo_codes')) {
            Schema::create('shop_promo_codes', function (Blueprint $table) {
                $table->id();
                $table->string('code')->unique();
                $table->string('discount_type')->default('percentage');
                $table->decimal('discount_value', 12, 2)->default(0.00);
                $table->decimal('min_purchase', 12, 2)->default(0.00);
                $table->integer('max_uses')->nullable();
                $table->integer('used_count')->default(0);
                $table->integer('per_user_limit')->default(1);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->string('status')->default('active');
                $table->timestamps();

                $table->index(['code', 'status']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shop_promo_codes');
    }
};
