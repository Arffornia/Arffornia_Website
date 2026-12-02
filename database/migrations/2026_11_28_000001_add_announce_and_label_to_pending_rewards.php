<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pending_rewards', function (Blueprint $table) {
            $table->boolean('announce')->default(false);
            $table->json('label')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pending_rewards', function (Blueprint $table) {
            $table->dropColumn(['announce', 'label']);
        });
    }
};
