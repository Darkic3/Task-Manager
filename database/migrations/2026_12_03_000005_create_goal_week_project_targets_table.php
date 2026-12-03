<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Amendment #2: weekly levels per project (same levels shape as goal_week_targets).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goal_week_project_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->date('week_start');
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->json('levels');
            $table->timestamps();

            $table->unique(['goal_id', 'week_start', 'project_id']);
            $table->index(['user_id', 'goal_id', 'week_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goal_week_project_targets');
    }
};
