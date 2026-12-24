<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['problem_reports', 'crash_reports'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('status', 16)->default('received');
                $table->string('staff_reply', 500)->nullable();
            });
        }
        DB::table('problem_reports')->whereNotNull('handled_at')->update(['status' => 'fixed']);
        Schema::table('problem_reports', fn (Blueprint $table) => $table->dropColumn('handled_at'));
    }

    public function down(): void
    {
        Schema::table('problem_reports', fn (Blueprint $table) => $table->timestamp('handled_at')->nullable());
        DB::table('problem_reports')->where('status', 'fixed')->update(['handled_at' => now()]);
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['status', 'staff_reply']));
        }
    }
};
