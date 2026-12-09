<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keystone originals locked in place by the mod's `arffornia:staged` wrapper: one row per original recipe id of an
 * unlock, with the wrapper body from the snapshot. `json`, not `jsonb`, so the verbatim recipe keeps its key order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staged_recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('milestone_unlock_id')->constrained()->cascadeOnDelete();
            $table->string('recipe_id');
            $table->json('body');
            $table->timestamps();
            $table->unique(['milestone_unlock_id', 'recipe_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staged_recipes');
    }
};
