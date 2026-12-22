<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Compared without dashes and case: the index alone would let the same UUID in twice, written two ways.
        $player = "lower(replace(uuid, '-', ''))";
        $duplicated = DB::table('users')->selectRaw($player)->groupByRaw($player)->havingRaw('count(*) > 1')->get()->count();
        $misspelled = DB::table('users')->whereRaw("length({$player}) = 32 and uuid <> {$player}")->count();
        if ($duplicated > 0 || $misspelled > 0) {
            throw new RuntimeException(
                "users.uuid cannot be made unique: {$duplicated} player UUID(s) have more than one account and "
                ."{$misspelled} account(s) store their UUID with dashes or capitals. This migration changed nothing. "
                .'List the accounts with `php artisan users:list-duplicates`, settle them, then run the migrations again.'
            );
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unique('uuid');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
        });
    }
};
