<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Study foundation: extend time_entries to represent study sessions.
     * - is_study: explicit study classifier (supports zero-page sessions).
     * - pages_read: NULL = no page info; 0 = valid review with no new pages.
     * - activity_type: optional (reading|review|test_analysis|memorization).
     * Existing rows default to is_study=false and are excluded from study totals.
     */
    public function up(): void
    {
        Schema::table('time_entries', function (Blueprint $table) {
            $table->boolean('is_study')->default(false)->after('category');
            $table->decimal('pages_read', 8, 1)->nullable()->after('is_study');
            $table->string('activity_type', 50)->nullable()->after('pages_read');
        });

        Schema::table('time_entries', function (Blueprint $table) {
            $table->index(['user_id', 'status', 'is_study', 'started_at'], 'te_user_status_study_started_index');
        });
    }

    public function down(): void
    {
        Schema::table('time_entries', function (Blueprint $table) {
            $table->dropIndex('te_user_status_study_started_index');
        });

        Schema::table('time_entries', function (Blueprint $table) {
            $table->dropColumn(['is_study', 'pages_read', 'activity_type']);
        });
    }
};
