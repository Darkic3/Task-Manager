<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Amendment #3: daily share per project (null project_id = whole goal).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goal_day_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('minutes')->nullable();
            $table->unsignedInteger('blocks')->nullable();
            $table->unsignedInteger('pages')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['goal_id', 'date', 'project_id']);
            $table->index(['user_id', 'goal_id', 'date']);
        });
    }

    public function down(): void
    {
        // MySQL treats NULL as distinct in unique keys, so (goal,date,NULL)
        // could repeat; enforced at the service layer instead. Schema stays.
        Schema::dropIfExists('goal_day_targets');
    }
};
