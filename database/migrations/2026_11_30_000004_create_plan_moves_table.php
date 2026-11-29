<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_item_id')->constrained()->cascadeOnDelete();
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->string('from_period', 30)->nullable();
            $table->string('to_period', 30)->nullable();
            // move|carry|backlog|cancel (see PlanMove::TYPES).
            $table->string('move_type', 20);
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->index(['plan_item_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_moves');
    }
};
