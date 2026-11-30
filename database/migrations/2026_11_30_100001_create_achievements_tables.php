<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Achievements and badges (spec 024). The website is the record of every unlock; the mod keeps a copy.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('achievements', function (Blueprint $table) {
            $table->string('id', 96)->primary();
            $table->unsignedInteger('version')->default(1);
            $table->json('document');
            $table->string('status', 16)->default('draft');
            // The catalogue version the mod polls is the highest revision: every publish or retire takes the next one.
            $table->unsignedInteger('catalogue_revision')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->string('updated_by', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('user_achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('achievement_id', 96);
            $table->unsignedSmallInteger('level')->default(1);
            $table->timestamp('unlocked_at');
            $table->string('source', 16);
            $table->string('team_id', 64)->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'achievement_id', 'level']);
            $table->index(['achievement_id', 'level']);
        });

        Schema::create('achievement_progress', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('achievement_id', 96);
            $table->unsignedBigInteger('value')->default(0);
            $table->timestamp('updated_at')->nullable();
            $table->primary(['user_id', 'achievement_id']);
        });

        Schema::create('achievement_stats', function (Blueprint $table) {
            $table->string('achievement_id', 96);
            $table->unsignedSmallInteger('level');
            $table->unsignedInteger('holders');
            $table->unsignedInteger('eligible');
            $table->float('share');
            $table->timestamp('computed_at');
            $table->primary(['achievement_id', 'level']);
        });

        Schema::create('user_badge_showcase', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('slot');
            $table->string('achievement_id', 96);
            $table->unsignedSmallInteger('level');
            $table->primary(['user_id', 'slot']);
        });

        Schema::create('user_achievement_scores', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('score')->default(0);
            $table->timestamp('reached_at')->nullable();
            $table->index(['score', 'reached_at']);
        });

        Schema::create('achievement_audit', function (Blueprint $table) {
            $table->id();
            $table->string('action', 24);
            $table->string('achievement_id', 96)->nullable();
            $table->unsignedSmallInteger('level')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor', 64)->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at');
            $table->index('achievement_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('show_badges')->default(true);
            $table->timestamp('achievements_paused_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['show_badges', 'achievements_paused_at']);
        });
        Schema::dropIfExists('achievement_audit');
        Schema::dropIfExists('user_achievement_scores');
        Schema::dropIfExists('user_badge_showcase');
        Schema::dropIfExists('achievement_stats');
        Schema::dropIfExists('achievement_progress');
        Schema::dropIfExists('user_achievements');
        Schema::dropIfExists('achievements');
    }
};
