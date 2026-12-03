<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('kind', 20)->default('exam');
            $table->date('exam_date');
            $table->date('start_date');
            $table->date('ramp_end_date')->nullable();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('baseline_daily_minutes');
            $table->unsignedSmallInteger('ideal_daily_minutes');
            $table->string('ramp_curve', 12)->default('linear');
            $table->unsignedTinyInteger('block_min_minutes')->default(25);
            $table->unsignedTinyInteger('active_day_min_minutes')->default(20);
            // Amendment #1: rest weekdays (0=Saturday..6=Friday, e.g. [6] = Friday).
            $table->json('rest_weekdays')->nullable();
            $table->string('status', 12)->default('active');
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goals');
    }
};
