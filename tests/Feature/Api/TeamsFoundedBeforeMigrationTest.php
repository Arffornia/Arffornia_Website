<?php

namespace Tests\Feature\Api;

use App\Models\Progression;
use App\Models\Team;
use App\Services\TeamService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TeamsFoundedBeforeMigrationTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs Postgres (DB_CONNECTION=pgsql): sqlite cannot drop the columns inside a transaction.');
        }
    }

    public function test_teams_founded_before_the_migration_still_know_their_founders_copies(): void
    {
        $teams = app(TeamService::class);
        [$founder, $friend, $first, $second] = [$this->player(), $this->player(), (string) Str::uuid(), (string) Str::uuid()];
        $real = $founder->solo_progression_id;
        $at = fn (int $second) => Carbon::createFromTimestamp(1_790_000_000 + $second);
        $teams->syncPlayerTeam($founder->uuid, $first, 'First', $at(10));
        $teams->syncPlayerTeam($friend->uuid, $first, 'First', $at(20), $founder->uuid);
        $teams->syncPlayerTeam($founder->uuid, $second, 'Second', $at(110));
        DB::table('teams')->where('id', $first)->update(['created_at' => $at(10)]);
        DB::table('teams')->where('id', $second)->update(['created_at' => $at(110)]);
        $describe = fn () => [
            DB::table('progressions')->orderBy('id')->pluck('copied_from_id', 'id')->all(),
            Team::orderBy('created_at')->get(['id', 'founder_progression_id', 'founder_left_at'])->toArray(),
        ];
        $before = $describe();

        $migration = require database_path('migrations/2026_12_25_000002_keep_progressions_through_team_changes.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $migration->down();
        $migration->up();

        $this->assertEquals($before, $describe());
        $teams->syncPlayerTeam($friend->uuid, null, null, $at(100));
        $this->assertSame($real, $founder->refresh()->active_progression_id);
        $this->assertNull(Progression::findOrFail($real)->merged_into_id);
    }
}
