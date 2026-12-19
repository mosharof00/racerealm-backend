<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('race_sessions', function (Blueprint $table): void {
            $table->json('timing_plan')->nullable();
        });

        Schema::table('race_finish_captures', function (Blueprint $table): void {
            $table->uuid('device_id')->nullable();
            $table->foreignId('duplicate_of')->nullable()
                ->constrained('race_finish_captures')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('race_finish_captures', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('duplicate_of');
            $table->dropColumn('device_id');
        });

        Schema::table('race_sessions', function (Blueprint $table): void {
            $table->dropColumn('timing_plan');
        });
    }
};
