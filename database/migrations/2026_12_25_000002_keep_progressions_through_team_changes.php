<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->timestamp('founder_left_at', 3)->nullable();
            $table->timestamp('others_left_at', 3)->nullable();
            $table->foreignId('founder_progression_id')->nullable()->constrained('progressions')->nullOnDelete();
        });
        Schema::table('progressions', function (Blueprint $table) {
            $table->foreignId('copied_from_id')->nullable()->index()->constrained('progressions')->nullOnDelete();
            $table->foreignId('merged_into_id')->nullable()->index()->constrained('progressions')->nullOnDelete();
        });

        $this->describeTeamsAlreadyFounded();
    }

    /** Each new team left its founder a copy, so going back from the newest team gives the copy each one left. */
    private function describeTeamsAlreadyFounded(): void
    {
        $teams = DB::table('teams')->join('users', 'users.id', '=', 'teams.founder_id')
            ->orderByDesc('teams.created_at')->orderByDesc('teams.id')
            ->get(['teams.id', 'teams.founder_id', 'teams.progression_id', 'users.team_id', 'users.team_synced_at', 'users.solo_progression_id']);
        $copies = [];
        foreach ($teams as $team) {
            $copyId = $copies[$team->founder_id] ?? $team->solo_progression_id;
            $copies[$team->founder_id] = $team->progression_id;
            if ($copyId !== null && $copyId !== $team->progression_id) {
                DB::table('progressions')->where('id', $copyId)->update(['copied_from_id' => $team->progression_id]);
            }
            if ($team->team_id !== $team->id) {
                DB::table('teams')->where('id', $team->id)->update(['founder_left_at' => $team->team_synced_at ?? now(), 'founder_progression_id' => $copyId]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('progressions', function (Blueprint $table) {
            $table->dropIndex(['merged_into_id']);
            $table->dropIndex(['copied_from_id']);
            $table->dropConstrainedForeignId('merged_into_id');
            $table->dropConstrainedForeignId('copied_from_id');
        });
        Schema::table('teams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('founder_progression_id');
            $table->dropColumn(['founder_left_at', 'others_left_at']);
        });
    }
};
