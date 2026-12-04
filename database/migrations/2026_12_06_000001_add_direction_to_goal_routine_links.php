<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goal_routine_links', function (Blueprint $table) {
            $table->string('direction', 12)->default('for')->after('role');
            $table->string('target_time', 5)->nullable()->after('target_note');
            $table->double('target_value')->nullable()->after('target_time');
            $table->index(['goal_id', 'direction']);
        });
    }

    public function down(): void
    {
        Schema::table('goal_routine_links', function (Blueprint $table) {
            $table->dropIndex(['goal_id_direction']);
            $table->dropColumn(['direction', 'target_time', 'target_value']);
        });
    }
};
