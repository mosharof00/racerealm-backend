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
        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained('carts')->cascadeOnDelete();
            $table->foreignId('shop_item_id')->constrained('shop_items')->cascadeOnDelete();
            $table->foreignId('variation_id')->nullable()->constrained('shop_item_variations')->nullOnDelete();
            $table->integer('quantity')->default(1);
            $table->decimal('price_snapshot', 12, 2)->default(0.00);
            $table->integer('points_snapshot')->default(0);
            $table->timestamps();

            $table->index(['cart_id', 'shop_item_id', 'variation_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cart_items');
    }
};
