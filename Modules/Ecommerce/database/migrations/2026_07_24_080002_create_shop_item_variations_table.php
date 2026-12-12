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
        Schema::create('shop_item_variations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_item_id')->constrained('shop_items')->cascadeOnDelete();
            $table->string('sku')->nullable();
            $table->decimal('regular_price', 12, 2)->default(0.00);
            $table->decimal('sale_price', 12, 2)->nullable();
            $table->timestamp('sale_end_date')->nullable();
            $table->integer('points_price')->nullable();
            $table->string('image_url')->nullable();
            $table->decimal('weight', 8, 2)->nullable();
            $table->decimal('length', 8, 2)->nullable();
            $table->decimal('width', 8, 2)->nullable();
            $table->decimal('height', 8, 2)->nullable();
            $table->boolean('manage_stock')->default(false);
            $table->integer('stock_quantity')->default(0);
            $table->string('stock_status')->default('in_stock');
            $table->json('attribute_values');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['shop_item_id', 'sku']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shop_item_variations');
    }
};
