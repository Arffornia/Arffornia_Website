<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 008 item 1 and spec 027: whole-number Arffs and an append-only ledger whose sum is cached in `users.money`.
 * Balances are reset to the starting amount (008 D3: test accounts only), written as each account's start entry.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('money_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('delta');
            $table->string('reason', 32);
            $table->string('ref', 191)->nullable();
            $table->string('idempotency_key', 191)->unique();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'id']);
            $table->index(['user_id', 'reason', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users ALTER COLUMN money TYPE BIGINT USING floor(money)::bigint');
            DB::statement('ALTER TABLE users ALTER COLUMN money SET DEFAULT 0');
        } else {
            Schema::table('users', function (Blueprint $table) {
                $table->bigInteger('money')->default(0)->change();
            });
        }

        $start = (int) config('shop.starting_money');
        DB::table('users')->update(['money' => $start]);
        DB::table('users')->orderBy('id')->select(['id', 'uuid'])->chunkById(500, function ($users) use ($start) {
            DB::table('money_ledger')->insert($users->map(fn ($user) => [
                'user_id' => $user->id,
                'delta' => $start,
                'reason' => 'start',
                'idempotency_key' => 'start:'.$user->uuid,
                'created_at' => now(),
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('money_ledger');

        Schema::table('users', function (Blueprint $table) {
            $table->float('money')->change();
        });
    }
};
