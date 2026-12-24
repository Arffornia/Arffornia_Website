<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A contract counts what players do, with the quest grammar, instead of items brought to a dock. The feature has never
// been on, so no row exists; the new columns are nullable only because the tables may.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orbital_contracts', function (Blueprint $table) {
            $table->renameColumn('item', 'icon');
            $table->renameColumn('crate_size', 'target');
            $table->dropColumn('share_until');
        });
        Schema::table('orbital_contracts', function (Blueprint $table) {
            $table->json('criteria')->nullable();
            $table->json('task')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orbital_contracts', function (Blueprint $table) {
            $table->dropColumn(['criteria', 'task']);
            $table->renameColumn('icon', 'item');
            $table->renameColumn('target', 'crate_size');
            $table->timestamp('share_until')->nullable();
        });
    }
};
