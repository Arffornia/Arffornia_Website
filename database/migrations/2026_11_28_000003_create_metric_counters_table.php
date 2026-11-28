<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metric_counters', function (Blueprint $table) {
            $table->id();
            $table->string('name', 96);
            $table->string('labels', 255)->default('');
            $table->double('value')->default(0);
            $table->unique(['name', 'labels']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('metric_counters');
    }
};
