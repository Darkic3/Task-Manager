<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('time_entry_task_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('time_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('seconds')->default(0);
            $table->decimal('pages', 8, 1)->default(0);
            $table->timestamps();

            $table->unique(['time_entry_id', 'task_id']);
            $table->index(['task_id', 'user_id']);
            $table->index(['time_entry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entry_task_shares');
    }
};
