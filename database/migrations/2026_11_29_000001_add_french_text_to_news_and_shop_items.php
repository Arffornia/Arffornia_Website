<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Arffornia_Website#100: the existing column is English, the `_fr` twin is French, either may be empty.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news', function (Blueprint $table) {
            $table->string('title_fr')->nullable();
            $table->text('content_fr')->nullable();
        });

        Schema::table('shop_items', function (Blueprint $table) {
            $table->string('name_fr')->nullable();
            $table->text('description_fr')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('news', fn (Blueprint $table) => $table->dropColumn(['title_fr', 'content_fr']));
        Schema::table('shop_items', fn (Blueprint $table) => $table->dropColumn(['name_fr', 'description_fr']));
    }
};
