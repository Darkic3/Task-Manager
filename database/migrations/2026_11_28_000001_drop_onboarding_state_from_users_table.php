<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Drop the onboarding quest state column.
     *
     * The whole onboarding feature lives on the `feature/onboarding-quests`
     * branch only. This migration removes its last database trace from
     * every other branch. Guarded so it also runs clean on databases where
     * the original add-column migration never ran.
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'onboarding_state')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('onboarding_state');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'onboarding_state')) {
            Schema::table('users', function (Blueprint $table) {
                $table->json('onboarding_state')->nullable()->after('vocab_remind_enabled');
            });
        }
    }
};
