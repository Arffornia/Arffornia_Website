<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec 027 cosmetics: the catalogue, who owns what (the source of truth for ownership) and what is equipped. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cosmetics', function (Blueprint $table) {
            $table->string('key', 128)->primary();
            $table->string('slot', 24);
            $table->json('name');
            $table->json('description');
            $table->json('earn')->nullable();
            $table->string('rarity', 16);
            $table->unsignedInteger('price')->nullable();
            $table->string('species', 64)->nullable();
            $table->boolean('supporter_style')->default(false);
            $table->boolean('event_only')->default(false);
            $table->timestamp('available_from')->nullable();
            $table->timestamp('available_until')->nullable();
            $table->unsignedInteger('asset_version')->default(1);
            $table->string('status', 16)->default('draft');
            $table->timestamps();
            $table->index(['status', 'slot']);
        });

        Schema::create('cosmetic_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('cosmetic_key', 128);
            $table->foreign('cosmetic_key')->references('key')->on('cosmetics')->restrictOnDelete();
            $table->string('source', 24);
            $table->string('source_ref', 191)->nullable();
            $table->timestamp('granted_at');
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason', 32)->nullable();
            // Arff purchases: what was paid, how many times, when the 24-hour undo was used (once per item)
            $table->unsignedInteger('price_paid')->nullable();
            $table->unsignedInteger('purchase_count')->default(0);
            $table->timestamp('undone_at')->nullable();
            $table->timestamp('first_equipped_at')->nullable();
            $table->unique(['user_id', 'cosmetic_key']);
        });

        Schema::create('cosmetic_loadouts', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('slot', 24);
            $table->string('cosmetic_key', 128);
            $table->foreign('cosmetic_key')->references('key')->on('cosmetics')->restrictOnDelete();
            $table->timestamp('updated_at')->nullable();
            $table->primary(['user_id', 'slot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cosmetic_loadouts');
        Schema::dropIfExists('cosmetic_entitlements');
        Schema::dropIfExists('cosmetics');
    }
};
