<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_items', function (Blueprint $table) {
            $table->boolean('is_bundle')->default(false)->after('workout_day_id');
            $table->foreignId('continued_from_id')->nullable()->after('is_bundle')->constrained('plan_items')->nullOnDelete();
            $table->timestamp('session_closed_at')->nullable()->after('execution_status');
            $table->index(['user_id', 'date', 'is_bundle'], 'plan_items_user_date_bundle_idx');
        });
    }

    public function down(): void
    {
        Schema::table('plan_items', function (Blueprint $table) {
            $table->dropIndex('plan_items_user_date_bundle_idx');
            $table->dropConstrainedForeignId('continued_from_id');
            $table->dropColumn(['is_bundle', 'session_closed_at']);
        });
    }
};
