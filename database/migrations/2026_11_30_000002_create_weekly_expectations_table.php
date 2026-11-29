<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weekly_expectations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('weekly_plan_id')->constrained()->cascadeOnDelete();
            $table->string('title', 255);
            $table->string('category', 100)->nullable();
            // duration|quantity|frequency|completion (see WeeklyExpectation::METRICS).
            $table->string('metric_type', 30);
            $table->decimal('target_value', 10, 2);
            $table->string('unit', 30)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['weekly_plan_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_expectations');
    }
};
