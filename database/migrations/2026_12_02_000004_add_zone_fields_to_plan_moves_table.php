<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_moves', function (Blueprint $table) {
            $table->time('from_time')->nullable()->after('from_period');
            $table->time('to_time')->nullable()->after('to_period');
            $table->foreignId('from_zone_id')->nullable()->after('to_time')->constrained('day_zones')->nullOnDelete();
            $table->foreignId('to_zone_id')->nullable()->after('from_zone_id')->constrained('day_zones')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('plan_moves', function (Blueprint $table) {
            $table->dropConstrainedForeignId('to_zone_id');
            $table->dropConstrainedForeignId('from_zone_id');
            $table->dropColumn(['from_time', 'to_time']);
        });
    }
};
