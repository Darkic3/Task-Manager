<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('day_logs', function (Blueprint $table) {
            // Nullable link back to the allocation the actuals were recorded for.
            // Standalone day logs keep working exactly as before.
            $table->foreignId('plan_item_id')->nullable()->after('time_entry_id')
                ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('day_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_item_id');
        });
    }
};
