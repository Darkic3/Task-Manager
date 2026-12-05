<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_rate_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained('projects')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('sample_count')->default(0);
            $table->decimal('units_sum', 12, 2)->default(0);
            $table->unsignedBigInteger('seconds_sum')->default(0);
            $table->unsignedInteger('last_suggested_count')->default(0);
            $table->boolean('is_stale')->default(false);
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_rate_stats');
    }
};
