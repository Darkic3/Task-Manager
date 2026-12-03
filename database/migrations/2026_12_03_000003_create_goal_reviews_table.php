<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goal_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->date('week_start');
            $table->text('what_worked')->nullable();
            $table->text('what_didnt')->nullable();
            $table->text('next_focus')->nullable();
            $table->json('suggestion_snapshot')->nullable();
            $table->timestamps();

            $table->unique(['goal_id', 'week_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goal_reviews');
    }
};
