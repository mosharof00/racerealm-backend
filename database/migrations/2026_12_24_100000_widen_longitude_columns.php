<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Longitudes run to 180, which needs three digits before the decimal point.
     * With two, Postgres rejected every place beyond 100 degrees east or west.
     */
    public function up(): void
    {
        foreach (['events', 'users'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->decimal('longitude', 11, 8)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        foreach (['events', 'users'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->decimal('longitude', 10, 8)->nullable()->change();
            });
        }
    }
};
