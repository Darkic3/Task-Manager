<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Study foundation: dedicated planned study target.
     * tasks.planned_pages is NULL-safe (NULL = unknown target).
     * Existing tasks.weight semantics are preserved; no backfill.
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->decimal('planned_pages', 8, 1)->nullable()->after('weight');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('planned_pages');
        });
    }
};
