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
        Schema::create('shop_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('shop_categories')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type')->default('simple');
            $table->text('short_description')->nullable();
            $table->longText('description')->nullable();
            $table->string('featured_image')->nullable();
            $table->json('images')->nullable();
            $table->string('status')->default('published');
            $table->boolean('is_featured')->default(false);
            $table->decimal('regular_price', 12, 2)->default(0.00);
            $table->decimal('sale_price', 12, 2)->nullable();
            $table->timestamp('sale_end_date')->nullable();
            $table->integer('points_price')->nullable();
            $table->string('sku')->nullable();
            $table->boolean('manage_stock')->default(false);
            $table->integer('stock_quantity')->default(0);
            $table->string('stock_status')->default('in_stock');
            $table->decimal('weight', 8, 2)->nullable();
            $table->decimal('length', 8, 2)->nullable();
            $table->decimal('width', 8, 2)->nullable();
            $table->decimal('height', 8, 2)->nullable();
            $table->string('tax_status')->default('none');
            $table->decimal('tax_rate', 5, 2)->default(0.00)->comment('Tax percentage (e.g. 5.00 for 5%)');
            $table->decimal('shipping_fee', 12, 2)->default(0.00)->comment('Flat shipping amount for this item');
            $table->boolean('downloadable')->default(false);
            $table->boolean('virtual')->default(false);
            $table->decimal('ratings_avg', 3, 2)->default(0.00);
            $table->integer('ratings_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['slug', 'status', 'category_id', 'is_featured', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shop_items');
    }
};
