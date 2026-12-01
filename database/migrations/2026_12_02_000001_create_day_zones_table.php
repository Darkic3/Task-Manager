<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('day_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('kind', 10)->default('focus'); // focus|fixed|free
            $table->string('color', 20)->nullable();
            $table->string('icon', 60)->nullable();
            $table->time('start_time');
            $table->time('end_time');
            // 0..6 with 0=Saturday (matches WeeklyPlan Saturday start). null = every day.
            $table->json('weekdays')->nullable();
            $table->unsignedInteger('capacity_minutes')->nullable();
            $table->string('legacy_period', 20)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('day_zones');
    }
};
