<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('weekly_plan_id')->constrained()->cascadeOnDelete();
            // Denormalized owner for per-user queries (matches DayLog/TimeEntry convention).
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Nullable: standalone activities have no task. nullOnDelete keeps the
            // plan item (with its title/history) when a task is removed.
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 255)->nullable();
            $table->date('date');
            // Optional config('routines.periods') key (morning/noon/...) or null.
            $table->string('period', 30)->nullable();
            $table->unsignedInteger('expected_minutes')->nullable();
            $table->decimal('expected_quantity', 10, 2)->nullable();
            $table->string('quantity_unit', 30)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            // pending|carried|backlog|cancelled (see PlanItem::DECISIONS).
            $table->string('decision_status', 20)->default('pending');
            $table->timestamps();

            $table->index(['weekly_plan_id', 'date']);
            $table->index(['user_id', 'date']);
            $table->index(['user_id', 'decision_status', 'date']);
            $table->index(['task_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_items');
    }
};
