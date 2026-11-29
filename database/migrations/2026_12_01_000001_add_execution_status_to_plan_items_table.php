<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_items', function (Blueprint $table) {
            // Standalone execution state, independent of decision_status.
            // Task-linked items derive their display state from the task instead.
            // not_started|in_progress|partial|completed
            $table->string('execution_status', 20)->default('not_started')->after('decision_status');
        });
    }

    public function down(): void
    {
        Schema::table('plan_items', function (Blueprint $table) {
            $table->dropColumn('execution_status');
        });
    }
};
