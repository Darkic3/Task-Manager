<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('day_logs', function (Blueprint $table) {
            // Optional links of a logged activity to a project or a goal.
            // Standalone day logs keep working without them.
            $table->foreignId('project_id')->nullable()->after('plan_item_id')
                ->constrained()->nullOnDelete();
            $table->foreignId('goal_id')->nullable()->after('project_id')
                ->constrained('goals')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('day_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('goal_id');
            $table->dropConstrainedForeignId('project_id');
        });
    }
};
