<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goal_week_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->date('week_start');
            $table->json('levels');
            // Amendment #4: per-date rest overrides stored as rest_dates json
            // (simpler than a separate table; reported decision).
            $table->json('rest_dates')->nullable();
            $table->text('note')->nullable();
            $table->string('origin', 12)->default('manual');
            $table->timestamps();

            $table->unique(['goal_id', 'week_start']);
            $table->index(['user_id', 'goal_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goal_week_targets');
    }
};
