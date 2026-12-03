<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// B5: link a free-text expectation to real data without breaking verbatim units.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('weekly_expectations', function (Blueprint $table) {
            $table->string('metric_source', 30)->nullable()->after('unit');
            $table->foreignId('routine_id')->nullable()->after('metric_source')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('weekly_expectations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('routine_id');
            $table->dropColumn('metric_source');
        });
    }
};
