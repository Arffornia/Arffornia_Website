<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('problem_reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('report_uuid')->unique();
            // A deleted account takes its reports with it: they hold a position and free text.
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('player_uuid', 32);
            $table->string('message', 500);
            $table->json('context');
            $table->text('error_lines')->nullable();
            // Base64 JPEG, in the database like crash_reports: the php container's disk is neither shared nor persistent.
            $table->longText('screenshot')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('problem_reports');
    }
};
