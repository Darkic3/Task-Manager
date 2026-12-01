<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_items', function (Blueprint $table) {
            $table->time('start_time')->nullable()->after('period');
            $table->time('end_time')->nullable()->after('start_time');
            $table->foreignId('day_zone_id')->nullable()->after('end_time')->constrained('day_zones')->nullOnDelete();
            // Table name verified in code: workout_days (see create_workout_days_table).
            $table->foreignId('workout_day_id')->nullable()->after('day_zone_id')->constrained('workout_days')->nullOnDelete();

            $table->unique(['user_id', 'date', 'workout_day_id'], 'plan_items_user_date_workout_unique');
        });
    }

    public function down(): void
    {
        Schema::table('plan_items', function (Blueprint $table) {
            $table->dropUnique('plan_items_user_date_workout_unique');
            $table->dropConstrainedForeignId('workout_day_id');
            $table->dropConstrainedForeignId('day_zone_id');
            $table->dropColumn(['start_time', 'end_time']);
        });
    }
};
