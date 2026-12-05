<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('measure_kind', 20)->nullable()->after('daily_goal_unit');
            $table->string('measure_unit_label', 30)->nullable()->after('measure_kind');
            $table->decimal('rate_per_hour', 8, 2)->nullable()->after('measure_unit_label');
            $table->decimal('minutes_per_unit', 6, 2)->nullable()->after('rate_per_hour');
            $table->decimal('total_volume', 10, 2)->nullable()->after('minutes_per_unit');
            $table->string('rate_source', 12)->nullable()->after('total_volume');
            $table->timestamp('rate_updated_at')->nullable()->after('rate_source');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->decimal('volume', 10, 2)->nullable()->after('planned_pages');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn(['volume']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn([
                'measure_kind',
                'measure_unit_label',
                'rate_per_hour',
                'minutes_per_unit',
                'total_volume',
                'rate_source',
                'rate_updated_at',
            ]);
        });
    }
};
