<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_item_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->decimal('planned_quantity', 8, 1)->nullable();
            $table->string('quantity_unit', 20)->nullable();
            $table->unsignedSmallInteger('planned_minutes')->nullable();
            $table->string('status', 10)->default('pending');
            $table->decimal('done_quantity', 8, 1)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['plan_item_id', 'task_id']);
            $table->index(['task_id']);
            $table->index(['user_id', 'task_id']);
            $table->index(['plan_item_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_item_tasks');
    }
};
