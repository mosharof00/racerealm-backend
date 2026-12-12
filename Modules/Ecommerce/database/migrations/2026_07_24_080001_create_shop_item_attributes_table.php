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
        Schema::create('shop_item_attributes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_item_id')->constrained('shop_items')->cascadeOnDelete();
            $table->string('name');
            $table->json('values');
            $table->boolean('is_visible')->default(true);
            $table->boolean('used_for_variations')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['shop_item_id', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shop_item_attributes');
    }
};
