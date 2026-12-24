<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// False for the rows already stored: `crash-reports:prune` keeps them unless it is told otherwise.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crash_reports', function (Blueprint $table) {
            $table->boolean('under_retention')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('crash_reports', function (Blueprint $table) {
            $table->dropColumn('under_retention');
        });
    }
};
