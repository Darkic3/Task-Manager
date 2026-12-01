<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('day_logs', function (Blueprint $table) {
            $table->string('goal_class', 10)->nullable()->after('law_direction');
            $table->index(['user_id', 'date', 'goal_class'], 'day_logs_user_date_goal_idx');
        });
    }

    public function down(): void
    {
        Schema::table('day_logs', function (Blueprint $table) {
            $table->dropIndex('day_logs_user_date_goal_idx');
            $table->dropColumn('goal_class');
        });
    }
};
