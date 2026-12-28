<?php

namespace Tests\Feature\Accounts;

use App\Models\Payment;
use App\Models\Progression;
use App\Models\ShopItem;
use App\Models\Team;
use App\Models\User;
use App\Services\TeamService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Api\ApiTestCase;

class DeleteAccountTest extends ApiTestCase
{
    private const NAME = 'Leaving_Player';

    private int $sequence = 1000;

    private function leaving(): User
    {
        return $this->player(['name' => self::NAME]);
    }

    private function deleteAccount(User $player): void
    {
        $this->artisan('account:delete', ['player' => $player->uuid])
            ->expectsConfirmation("Delete {$player->name} for good?", 'yes')->assertSuccessful();
    }

    private function complete(User $player, string $goal): void
    {
        $progressionId = $player->refresh()->active_progression_id;
        DB::table('progression_milestones')->insert([
            'progression_id' => $progressionId, 'milestone_key' => $goal, 'completed_at' => now(), 'completed_by' => $player->uuid,
        ]);
        DB::table('progression_events')->insert([
            'progression_id' => $progressionId, 'type' => 'milestone_completed', 'event_id' => "evt-{$goal}", 'milestone_key' => $goal,
            'actor' => $player->uuid, 'occurred_at' => now(),
        ]);
    }

    /** @return list<string> */
    private function goalsOf(int $progressionId): array
    {
        return DB::table('progression_milestones')->where('progression_id', $progressionId)->orderBy('milestone_key')->pluck('milestone_key')->all();
    }

    /** One row for each column of the schema that can name a player, whatever the table. */
    private function fillEveryTable(User $player): void
    {
        foreach ($this->columnsNamingPlayers() as [$table, $column]) {
            $value = match ($column) {
                'player_uuid', 'completed_by' => $player->uuid,
                'actor' => $table === 'progression_events' ? $player->uuid : "game:{$player->name}",
                'updated_by' => $player->name,
                default => $player->id,
            };
            $this->insertRow($table, [$column => $value]);
        }
        $player->createToken('launcher');
        DB::table('achievement_audit')->where('user_id', $player->id)->update(['reason' => 'For '.self::NAME]);
    }

    /** @return list<array{string, string}> */
    private function columnsNamingPlayers(): array
    {
        $found = [];
        foreach ($this->tables() as $table) {
            $keys = collect(Schema::getForeignKeys($table))->where('foreign_table', 'users')->pluck('columns')->flatten()->all();
            $byName = array_intersect(['user_id', 'player_uuid', 'completed_by', 'actor', 'updated_by'], Schema::getColumnListing($table));
            foreach (array_unique([...$keys, ...$byName]) as $column) {
                $found[] = [$table, $column];
            }
        }

        return $found;
    }

    /** @return list<string> */
    private function tables(): array
    {
        return array_column(Schema::getTables(DB::getDriverName() === 'pgsql' ? 'public' : null), 'name');
    }

    /**
     * Fills what the table requires, with a parent row where it needs one.
     *
     * @param  array<string, mixed>  $values
     */
    private function insertRow(string $table, array $values): object
    {
        $parents = collect(Schema::getForeignKeys($table))->mapWithKeys(fn (array $key) => [$key['columns'][0] => $key]);
        foreach (Schema::getColumns($table) as $column) {
            $name = $column['name'];
            if (isset($values[$name]) || $column['nullable'] || $column['default'] !== null || $column['auto_increment']) {
                continue;
            }
            $unique = ++$this->sequence;
            $values[$name] = match (true) {
                $parents->has($name) && $parents[$name]['foreign_table'] === 'users' => $this->player()->id,
                $parents->has($name) => $this->insertRow($parents[$name]['foreign_table'], [])->{$parents[$name]['foreign_columns'][0]},
                $column['type_name'] === 'uuid' || $name === 'report_uuid' || $name === 'event_id' || $name === 'delivery_id' => (string) Str::uuid(),
                str_contains($column['type_name'], 'int') || $column['type_name'] === 'numeric' => $unique,
                str_contains($column['type_name'], 'date') || str_contains($column['type_name'], 'time') => now()->addDays($unique),
                str_starts_with($column['type_name'], 'json') => '{}',
                $name === 'currency' => 'eur',
                default => "x{$unique}",
            };
        }
        DB::table($table)->insert($values);

        return DB::table($table)->where(array_filter($values, fn (mixed $value) => $value !== '{}'))->firstOrFail();
    }

    /** @return list<string> every `table.column` where the player can still be recognised */
    private function placesNaming(User $player): array
    {
        $places = [];
        $byId = collect($this->columnsNamingPlayers())->reject(fn (array $entry) => in_array($entry[1], ['player_uuid', 'completed_by', 'actor', 'updated_by'], true))
            ->map(fn (array $entry) => implode('.', $entry))->flip();
        foreach ($this->tables() as $table) {
            foreach (DB::table($table)->get() as $row) {
                foreach ((array) $row as $column => $value) {
                    $isWritten = is_string($value) && (stripos($value, $player->name) !== false || stripos($value, $player->uuid) !== false);
                    if ($isWritten || ($byId->has("{$table}.{$column}") && $value === $player->id)) {
                        $places[] = "{$table}.{$column}";
                    }
                }
            }
        }

        return array_values(array_unique($places));
    }

    public function test_a_deleted_player_is_named_nowhere_in_the_database(): void
    {
        $player = $this->leaving();
        $this->fillEveryTable($player);
        app(TeamService::class)->handlePlayerJoin($player->uuid, (string) Str::uuid(), self::NAME."'s Team");
        $this->complete($player, 'first_goal');
        $filled = array_map(fn (array $entry) => implode('.', $entry), $this->columnsNamingPlayers());
        $this->assertSame([], array_diff($filled, $this->placesNaming($player)), 'every column is tried');

        $this->deleteAccount($player);

        $this->assertSame([], $this->placesNaming($player));
    }

    public function test_a_teammate_keeps_the_progression_when_the_founder_is_deleted(): void
    {
        [$founder, $friend] = [$this->leaving(), $this->player()];
        $teamId = (string) Str::uuid();
        $this->complete($founder, 'before_the_team');
        app(TeamService::class)->handlePlayerJoin($founder->uuid, $teamId, 'Builders');
        app(TeamService::class)->handlePlayerJoin($friend->uuid, $teamId, 'Builders');
        $this->complete($founder, 'by_the_founder');
        $this->complete($friend, 'by_the_friend');
        $goals = ['before_the_team', 'by_the_founder', 'by_the_friend'];

        $this->deleteAccount($founder);

        $team = Team::findOrFail($teamId);
        $this->assertSame($friend->id, $team->founder_id);
        $this->assertSame($team->progression_id, $friend->refresh()->active_progression_id);
        $this->assertSame($goals, $this->goalsOf($team->progression_id));

        $this->travel(1)->minutes();
        app(TeamService::class)->handlePlayerLeave($friend->uuid);
        $this->assertSame($goals, $this->goalsOf($friend->refresh()->active_progression_id), 'and still has it after closing the team');
    }

    public function test_a_founder_keeps_the_progression_when_a_teammate_is_deleted(): void
    {
        [$founder, $friend] = [$this->player(), $this->leaving()];
        $teamId = (string) Str::uuid();
        app(TeamService::class)->handlePlayerJoin($founder->uuid, $teamId, 'Builders');
        app(TeamService::class)->handlePlayerJoin($friend->uuid, $teamId, 'Builders');
        $this->complete($friend, 'by_the_friend');

        $this->deleteAccount($friend);

        $this->assertSame($founder->id, Team::findOrFail($teamId)->founder_id);
        $this->assertSame(['by_the_friend'], $this->goalsOf($founder->refresh()->active_progression_id));
    }

    public function test_a_player_alone_in_their_team_leaves_no_progression_behind(): void
    {
        $player = $this->leaving();
        app(TeamService::class)->handlePlayerJoin($player->uuid, (string) Str::uuid(), 'Alone');

        $this->deleteAccount($player);

        $this->assertSame(0, Progression::count());
        $this->assertSame(0, Team::withTrashed()->count());
    }

    public function test_a_payment_in_real_money_stays_without_its_buyer(): void
    {
        $player = $this->leaving();
        $payment = Payment::factory()->create(['user_id' => $player->id, 'stripe_payment_intent_id' => 'pi_kept']);

        $this->deleteAccount($player);

        $payment->refresh();
        $this->assertNull($payment->user_id);
        $this->assertSame([500, 'pi_kept'], [$payment->amount_cents, $payment->stripe_payment_intent_id]);
    }

    public function test_a_buyer_of_the_shop_can_be_deleted(): void
    {
        $player = $this->leaving();
        DB::table('user_sale')->insert(['user_id' => $player->id, 'shop_item_id' => ShopItem::factory()->create()->id]);

        $player->delete();

        $this->assertDatabaseCount('user_sale', 0);
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $player = $this->leaving();
        $this->fillEveryTable($player);
        $before = $this->placesNaming($player);

        $this->artisan('account:delete', ['player' => strtolower(self::NAME), '--dry-run' => true])
            ->expectsOutputToContain('Dry run')->assertSuccessful();

        $this->assertSame($before, $this->placesNaming($player));
    }

    public function test_nothing_is_written_without_a_confirmation(): void
    {
        $player = $this->leaving();

        $this->artisan('account:delete', ['player' => $player->name])
            ->expectsConfirmation('Delete '.self::NAME.' for good?', 'no')->assertFailed();

        $this->assertModelExists($player);
    }

    public function test_an_ambiguous_name_is_refused(): void
    {
        [$first, $second] = [$this->leaving(), $this->leaving()];

        $this->artisan('account:delete', ['player' => self::NAME])->expectsOutputToContain($second->uuid)->assertFailed();

        $this->assertModelExists($first);
    }
}
