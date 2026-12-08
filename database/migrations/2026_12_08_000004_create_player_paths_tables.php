<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec 027 player paths: XP and level per player and path, an XP ledger, the quest catalogue and level grants. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('active_path', 16)->nullable();
            $table->timestamp('path_switched_at')->nullable();
            // End-of-tour XP kept for the first path picked ("Later" on the tour's path card)
            $table->unsignedInteger('path_xp_banked')->default(0);
        });

        Schema::create('player_paths', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('path', 16);
            $table->unsignedInteger('xp')->default(0);
            $table->unsignedTinyInteger('level')->default(1);
            $table->timestamps();
            $table->unique(['user_id', 'path']);
        });

        Schema::create('path_xp_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('path', 16);
            $table->integer('delta');
            $table->string('source', 16);
            $table->string('ref', 191)->nullable();
            $table->string('idempotency_key', 191)->unique();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'path']);
        });

        Schema::create('path_quests', function (Blueprint $table) {
            $table->id();
            $table->string('key', 128)->unique();
            $table->string('path', 16);
            $table->string('band', 8);
            $table->unsignedInteger('xp');
            $table->unsignedInteger('arffs');
            $table->json('document');
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 16)->default('draft');
            $table->timestamps();
            $table->index(['path', 'status']);
        });

        Schema::create('path_level_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('path', 16);
            $table->unsignedTinyInteger('level');
            $table->foreignId('pending_reward_id')->nullable()->constrained('pending_rewards')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'path', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('path_level_grants');
        Schema::dropIfExists('path_quests');
        Schema::dropIfExists('path_xp_events');
        Schema::dropIfExists('player_paths');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['active_path', 'path_switched_at', 'path_xp_banked']);
        });
    }
};
