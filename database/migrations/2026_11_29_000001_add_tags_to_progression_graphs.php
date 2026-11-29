<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec 017: `graphs[].tags`, the mod tags of a graph (tech, magic, farming...) for the viewer filters. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('progression_graphs', function (Blueprint $table) {
            $table->json('tags')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('progression_graphs', function (Blueprint $table) {
            $table->dropColumn('tags');
        });
    }
};
