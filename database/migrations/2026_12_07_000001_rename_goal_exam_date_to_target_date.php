<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1) exam_date → target_date (rename only, nullable preserved).
        if (Schema::hasColumn('goals', 'exam_date') && ! Schema::hasColumn('goals', 'target_date')) {
            Schema::table('goals', function (Blueprint $table) {
                $table->renameColumn('exam_date', 'target_date');
            });
        }

        // 2) Default kind 'exam' → 'general'.
        try {
            Schema::table('goals', function (Blueprint $table) {
                $table->string('kind', 20)->default('general')->change();
            });
        } catch (\Throwable $e) {
            // SQLite cannot MODIFY column default without a rebuild; MySQL path above covers tests/prod.
            if (DB::getDriverName() !== 'sqlite') {
                throw $e;
            }
        }

        // 3) Existing rows: kind='exam' → 'general' (exam stays an allowed label, no behavior change).
        DB::table('goals')->where('kind', 'exam')->update(['kind' => 'general']);
    }

    public function down(): void
    {
        DB::table('goals')->where('kind', 'general')->update(['kind' => 'exam']);

        try {
            Schema::table('goals', function (Blueprint $table) {
                $table->string('kind', 20)->default('exam')->change();
            });
        } catch (\Throwable $e) {
            if (DB::getDriverName() !== 'sqlite') {
                throw $e;
            }
        }

        if (Schema::hasColumn('goals', 'target_date') && ! Schema::hasColumn('goals', 'exam_date')) {
            Schema::table('goals', function (Blueprint $table) {
                $table->renameColumn('target_date', 'exam_date');
            });
        }
    }
};
