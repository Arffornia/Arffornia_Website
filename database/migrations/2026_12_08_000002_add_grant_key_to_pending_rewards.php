<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec 027: a grant that must happen once (a path level, a stage key per member, a payment) carries a unique key. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pending_rewards', function (Blueprint $table) {
            $table->string('grant_key', 191)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('pending_rewards', function (Blueprint $table) {
            $table->dropUnique(['grant_key']);
            $table->dropColumn('grant_key');
        });
    }
};
