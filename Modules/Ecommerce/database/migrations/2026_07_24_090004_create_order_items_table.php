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
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('shop_item_id')->constrained('shop_items');
            $table->foreignId('variation_id')->nullable()->constrained('shop_item_variations')->nullOnDelete();
            $table->string('name_snapshot');
            $table->string('sku_snapshot')->nullable();
            $table->decimal('unit_price', 12, 2)->default(0.00);
            $table->integer('points_price')->default(0);
            $table->integer('quantity')->default(1);
            $table->decimal('line_total', 12, 2)->default(0.00);
            $table->json('download_urls')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'shop_item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
