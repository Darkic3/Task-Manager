<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V0: a study box remembers the parent task it stands for. When every child
 * of that parent is done, the parent completes by the canonical path.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_items', function (Blueprint $table) {
            $table->foreignId('parent_task_id')->nullable()->after('task_id')
                ->constrained('tasks')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('plan_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_task_id');
        });
    }
};
