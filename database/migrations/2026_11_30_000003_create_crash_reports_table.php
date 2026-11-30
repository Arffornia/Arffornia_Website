<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Reports are kept in the database, not on disk: the php container's disk is neither shared nor persistent.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crash_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('environment', 32);
            $table->string('launcher_version', 64)->nullable();
            // Windows exit codes are unsigned 32-bit values (0xC0000005 does not fit in an int).
            $table->bigInteger('exit_code')->nullable();
            $table->text('comment')->nullable();
            $table->string('first_exception', 500)->nullable();
            $table->longText('crash_report')->nullable();
            $table->longText('latest_log')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crash_reports');
    }
};
