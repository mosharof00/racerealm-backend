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
        Schema::create('shop_item_tag', function (Blueprint $table) {
            $table->unsignedBigInteger('shop_item_id');
            $table->foreignId('shop_tag_id')->constrained('shop_tags')->cascadeOnDelete();
            $table->primary(['shop_item_id', 'shop_tag_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shop_item_tag');
    }
};
