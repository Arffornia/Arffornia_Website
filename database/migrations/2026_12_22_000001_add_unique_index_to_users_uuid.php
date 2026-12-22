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
        $duplicated = DB::table('users')
            ->selectRaw("lower(replace(uuid, '-', '')) as player")
            ->groupBy('player')
            ->havingRaw('count(*) > 1')
            ->get()
            ->count();
        if ($duplicated > 0) {
            throw new RuntimeException(
                "{$duplicated} player UUID(s) have more than one account, so users.uuid cannot be made unique. "
                .'This migration changed nothing. List the accounts with `php artisan users:list-duplicates`, '
                .'decide which one each player keeps, then run the migrations again.'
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
