<?php

namespace Tests\Feature;

use App\Achievements\ScoreService;
use App\Cosmetics\CosmeticRefused;
use App\Cosmetics\Wardrobe;
use App\Economy\Wallet;
use App\Models\Cosmetic;
use App\Models\CosmeticEntitlement;
use App\Models\Milestone;
use App\Models\MoneyLedgerEntry;
use App\Models\Payment;
use App\Models\PendingReward;
use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\Team;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\Vote;
use App\Paths\PathProgress;
use App\Repositories\UserRepository;
use App\Rewards\RewardGrants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class PlayersResetTest extends TestCase
{
    use RefreshDatabase;

    private const QUEST = 'arffornia:workshop/alloy_run';

    private const SUPPORTER_TITLE = 'arffornia:title/supporter';

    private const HAT = 'arffornia:hat/hard_hat';

    /** Emptied completely when nobody bought or was given anything. */
    private const ERASED = [
        'progression_milestones', 'progression_deliveries', 'progression_events', 'milestone_user',
        'path_level_grants', 'path_xp_events', 'player_paths',
        'user_badge_showcase', 'user_achievement_scores', 'user_achievements', 'achievement_progress', 'achievement_stats',
        'orbital_contract_deliveries', 'orbital_contract_players', 'orbital_contract_lifts', 'orbital_contract_weeks', 'orbital_contracts',
        'player_playtime', 'votes', 'cosmetic_loadouts', 'cosmetic_entitlements', 'pending_rewards',
    ];

    /** Rows stay, some of their columns go back to zero. */
    private const SET_TO_ZERO = ['users', 'progressions', 'money_ledger'];

    private const KEPT = [
        'teams', 'payments', 'stripe_events', 'user_sale', 'personal_access_tokens', 'sessions', 'service_accounts',
        'achievements', 'achievement_audit', 'cosmetics', 'path_quests', 'shop_items', 'news', 'launcher_images',
        'stages', 'milestones', 'milestone_closure', 'milestone_requirements', 'milestone_unlocks', 'recipes', 'staged_recipes',
        'progression_graphs', 'model_snapshots', 'progression_drafts', 'progression_draft_entries',
        'crash_reports', 'problem_reports', 'tutorial_events', 'metric_counters', 'cache', 'cache_locks', 'migrations',
    ];

    private Stage $first;

    private Stage $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->first = Stage::factory()->create(['number' => 1]);
        $this->second = Stage::factory()->create(['number' => 2]);
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        $this->artisan('paths:seed-quests')->assertSuccessful();
    }

    private function account(string $name): User
    {
        return app(UserRepository::class)->createUser($name, str_replace('-', '', (string) Str::uuid()));
    }

    /** A player with something in every table that a reset empties. */
    private function veteran(): User
    {
        $player = $this->account('Veteran');
        $id = $player->id;
        $paths = app(PathProgress::class);
        $paths->tutorialCompleted($player);
        $paths->choose($player, 'workshop');
        $paths->completeQuest($player, self::QUEST);

        $progression = $player->solo_progression_id;
        DB::table('progressions')->where('id', $progression)->update(['max_stage_id' => $this->second->id, 'open_stage' => 2, 'evaluated_version' => 6, 'completed_milestones' => '[4]']);
        DB::table('progression_milestones')->insert(['progression_id' => $progression, 'milestone_key' => 'create:press', 'completed_at' => now(), 'completed_by' => $player->uuid]);
        DB::table('progression_deliveries')->insert(['progression_id' => $progression, 'stage_number' => 1, 'item' => 'arffornia:seed_core', 'count' => 32]);
        DB::table('progression_events')->insert(['progression_id' => $progression, 'type' => 'milestone_completed', 'event_id' => 'event-1', 'occurred_at' => now()]);

        $milestone = Milestone::create(['name' => 'Press', 'description' => 'First', 'stage_id' => $this->first->id, 'reward_progress_points' => 10, 'icon_type' => 'tech', 'x' => 1, 'y' => 2]);
        DB::table('milestone_user')->insert(['milestone_id' => $milestone->id, 'user_id' => $id]);
        DB::table('progressions')->where('id', $progression)->update(['current_milestone_id' => $milestone->id]);

        UserAchievement::factory()->create(['user_id' => $id, 'achievement_id' => 'arffornia:first_steps', 'source' => 'game']);
        DB::table('user_badge_showcase')->insert(['user_id' => $id, 'slot' => 1, 'achievement_id' => 'arffornia:first_steps', 'level' => 1]);
        DB::table('user_achievement_scores')->insert(['user_id' => $id, 'score' => 10]);
        DB::table('achievement_progress')->insert(['user_id' => $id, 'achievement_id' => 'arffornia:first_steps', 'value' => 3]);
        DB::table('achievement_stats')->insert(['achievement_id' => 'arffornia:first_steps', 'level' => 1, 'holders' => 1, 'eligible' => 1, 'share' => 1, 'computed_at' => now()]);

        $contract = DB::table('orbital_contracts')->insertGetId(['key' => 'iron', 'status' => 'open', 'live' => 1, 'icon' => 'minecraft:iron_ingot', 'target' => 1, 'name' => '{}', 'brief' => '{}', 'reward' => '[]']);
        DB::table('orbital_contract_deliveries')->insert(['delivery_id' => (string) Str::uuid(), 'contract_id' => $contract, 'user_id' => $id, 'crates' => 1, 'accepted' => 1, 'occurred_at' => now()]);
        DB::table('orbital_contract_players')->insert(['contract_id' => $contract, 'user_id' => $id, 'crates' => 1]);
        DB::table('orbital_contract_lifts')->insert(['contract_id' => $contract, 'lift_on' => '2026-12-21', 'crates' => 1]);
        DB::table('orbital_contract_weeks')->insert(['week' => '2026-12-21', 'outcome' => 'opened', 'active_players' => 1]);

        DB::table('player_playtime')->insert(['user_id' => $id, 'day' => '2026-12-20', 'seconds' => 3600]);
        Vote::factory()->create(['user_id' => $id]);
        app(RewardGrants::class)->queue($player, [['type' => 'cosmetic', 'key' => 'arffornia:hat/hard_hat_gold']], PendingReward::SOURCE_STREAK, null);
        DB::table('cosmetic_loadouts')->insert(['user_id' => $id, 'slot' => 'hat', 'cosmetic_key' => 'arffornia:hat/hard_hat_gold']);

        $player->forceFill(['progress_point' => 900, 'stage_id' => $this->second->id, 'day_streak' => 6, 'best_streak' => 9, 'last_streak_date' => '2026-12-23', 'grade' => 'baron', 'role' => 'user,admin', 'show_in_rankings' => false])->save();

        return $player->refresh();
    }

    private function paySupporterPack(User $player): PendingReward
    {
        $reward = app(RewardGrants::class)->queue($player, [['type' => 'currency', 'amount' => 1500], ['type' => 'cosmetic', 'key' => self::SUPPORTER_TITLE]], PendingReward::SOURCE_SUPPORTER, 'payment:1');
        Payment::factory()->create(['user_id' => $player->id, 'product' => 'supporter', 'arffs' => 1500, 'pending_reward_id' => $reward->id]);

        return $reward;
    }

    /** @return array<string, string> every row of the database, per table */
    private function contents(): array
    {
        $tables = array_map(fn (string $table) => Str::afterLast($table, '.'), Schema::getTableListing());

        return array_combine($tables, array_map(fn (string $table) => DB::table($table)->get()->map(fn ($row) => json_encode($row))->sort()->implode("\n"), $tables));
    }

    /** @return array<string, int> */
    private function countsPrintedBy(string $command): array
    {
        $this->withoutMockingConsoleOutput()->artisan($command);
        preg_match_all('/^\|\s*(.+?)\s*\|\s*(\d+)\s*\|$/m', Artisan::output(), $rows);

        return array_combine($rows[1], array_map(intval(...), $rows[2]));
    }

    public function test_it_writes_nothing_without_the_write_flag(): void
    {
        $this->paySupporterPack($this->veteran());
        $before = $this->contents();

        $this->artisan('players:reset')->expectsOutputToContain('Dry run: nothing was written')->assertSuccessful();

        $this->assertSame($before, $this->contents());
    }

    public function test_the_dry_run_announces_exactly_what_the_reset_does(): void
    {
        $this->paySupporterPack($this->veteran());
        $this->buyerOf(self::HAT);

        $announced = $this->countsPrintedBy('players:reset');
        $done = $this->countsPrintedBy('players:reset --write');

        $this->assertSame($announced, $done);
        $this->assertSame(1, $done['progression_milestones']);
    }

    public function test_it_empties_every_table_filled_by_playing(): void
    {
        $this->veteran();
        foreach (self::ERASED as $table) {
            $this->assertGreaterThan(0, DB::table($table)->count(), "The veteran has nothing in {$table}.");
        }

        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();

        foreach (self::ERASED as $table) {
            $this->assertSame(0, DB::table($table)->count(), "{$table} is not empty.");
        }
    }

    public function test_a_reset_player_is_a_new_player_with_the_same_account_rank_and_roles(): void
    {
        $player = $this->veteran();
        $token = $player->createToken('launcher');
        $new = $this->account('Newcomer');
        $played = ['money', 'progress_point', 'stage_id', 'day_streak', 'best_streak', 'last_streak_date', 'active_path', 'path_switched_at', 'path_xp_banked'];

        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();

        $after = User::findOrFail($player->id);
        $this->assertEquals(User::findOrFail($new->id)->only($played), $after->only($played));
        $this->assertSame($player->only(['name', 'uuid', 'grade', 'role', 'show_in_rankings']), $after->only(['name', 'uuid', 'grade', 'role', 'show_in_rankings']));
        $this->assertModelExists($token->accessToken);
        $state = ['max_stage_id', 'current_milestone_id', 'completed_milestones', 'open_stage', 'evaluated_version'];
        $this->assertSame($new->soloProgression->fresh()->only($state), $after->soloProgression->only($state));
    }

    public function test_a_team_keeps_its_members_and_loses_its_progression(): void
    {
        $player = $this->veteran();
        $team = Team::create(['id' => (string) Str::uuid(), 'name' => 'Crew', 'progression_id' => $player->solo_progression_id]);
        $player->forceFill(['team_id' => $team->id])->save();

        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();

        $this->assertSame($team->id, $player->fresh()->team_id);
        $this->assertNull($team->progression->fresh()->open_stage);
    }

    public function test_purchases_and_staff_gifts_stay_and_paid_arffs_come_back(): void
    {
        $player = $this->veteran();
        $paid = $this->paySupporterPack($player);
        app(Wallet::class)->debit($player, 1600, Wallet::REASON_SHOP, 'spent');
        $item = ShopItem::factory()->create();
        DB::table('user_sale')->insert(['user_id' => $player->id, 'shop_item_id' => $item->id]);
        $bought = PendingReward::create(['user_id' => $player->id, 'shop_item_id' => $item->id, 'contents' => [], 'source' => PendingReward::SOURCE_SHOP]);
        $gift = PendingReward::create(['user_id' => $player->id, 'contents' => [], 'source' => PendingReward::SOURCE_ADMIN]);
        $badge = UserAchievement::factory()->create(['user_id' => $player->id, 'source' => UserAchievement::SOURCE_ADMIN]);
        DB::table('cosmetic_loadouts')->insert(['user_id' => $player->id, 'slot' => 'title', 'cosmetic_key' => self::SUPPORTER_TITLE]);

        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();

        foreach ([$paid, $bought, $gift, $badge] as $kept) {
            $this->assertModelExists($kept);
        }
        $this->assertSame([1, 1], [Payment::count(), DB::table('user_sale')->count()]);
        $this->assertSame([self::SUPPORTER_TITLE], CosmeticEntitlement::pluck('cosmetic_key')->all());
        $this->assertSame([self::SUPPORTER_TITLE], DB::table('cosmetic_loadouts')->pluck('cosmetic_key')->all());
        $this->assertSame((int) config('shop.starting_money') + 1500, $player->fresh()->money);
    }

    public function test_a_paid_item_also_earned_in_the_game_stays_tied_to_its_payment(): void
    {
        $player = $this->account('Supporter');
        $reward = $this->paySupporterPack($player);
        app(RewardGrants::class)->queue($player, [['type' => 'cosmetic', 'key' => self::SUPPORTER_TITLE]], PendingReward::SOURCE_STREAK, null);
        $this->assertSame(PendingReward::SOURCE_STREAK, CosmeticEntitlement::sole()->source);

        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();

        $this->assertSame([PendingReward::SOURCE_SUPPORTER, "pending_reward:{$reward->id}"], array_values(CosmeticEntitlement::sole()->only(['source', 'source_ref'])));
    }

    public function test_a_quest_pays_its_xp_and_arffs_again_after_a_reset(): void
    {
        $player = $this->veteran();
        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();
        $paths = app(PathProgress::class);
        $paths->choose($player, 'workshop');

        $answer = $paths->completeQuest($player, self::QUEST);

        $this->assertFalse($answer['replayed']);
        $this->assertGreaterThan(0, $answer['arffs']);
    }

    public function test_a_cosmetic_bought_before_a_reset_stays_and_its_purchase_can_no_longer_be_undone(): void
    {
        $player = $this->buyerOf(self::HAT);
        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();
        $start = (int) config('shop.starting_money');

        try {
            app(Wardrobe::class)->undo($player, self::HAT);
            $this->fail('The purchase was undone.');
        } catch (CosmeticRefused $e) {
            $this->assertSame('not_undoable', $e->reason);
        }
        app(Wardrobe::class)->grant($player, self::HAT, PendingReward::SOURCE_STREAK);

        $this->assertBalance($start, $player);
        $this->assertCount(1, app(Wardrobe::class)->owned($player));
    }

    public function test_a_cosmetic_bought_then_earned_can_be_bought_and_undone_again_after_a_reset(): void
    {
        $player = $this->buyerOf(self::HAT);
        $wardrobe = app(Wardrobe::class);
        $wardrobe->grant($player, self::HAT, PendingReward::SOURCE_STREAK);
        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();
        $start = (int) config('shop.starting_money');
        $this->assertCount(0, $wardrobe->owned($player));

        $wardrobe->buy($player, self::HAT);
        $this->assertBalance($start - 100, $player);

        $wardrobe->undo($player, self::HAT);
        $this->assertBalance($start, $player);
    }

    private function buyerOf(string $key): User
    {
        config(['shop.cosmetics_shown_in_game' => [$key]]);
        Cosmetic::whereKey($key)->update(['price' => 100]);
        $player = $this->account('Buyer');
        app(Wardrobe::class)->buy($player, $key);

        return $player;
    }

    private function assertBalance(int $expected, User $player): void
    {
        $this->assertSame($expected, (int) $player->fresh()->money);
        $this->assertSame($expected, (int) MoneyLedgerEntry::where('user_id', $player->id)->sum('delta'));
    }

    public function test_the_ledger_keeps_its_history_and_matches_every_balance(): void
    {
        $player = $this->veteran();
        $rows = MoneyLedgerEntry::count();

        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();

        $this->assertSame($rows + 1, MoneyLedgerEntry::count());
        $this->assertSame($player->fresh()->money, (int) MoneyLedgerEntry::where('user_id', $player->id)->sum('delta'));
    }

    public function test_a_second_reset_changes_no_balance(): void
    {
        $this->veteran();
        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();
        $rows = MoneyLedgerEntry::count();

        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();

        $this->assertSame($rows, MoneyLedgerEntry::count());
    }

    public function test_it_repairs_a_balance_that_has_no_ledger_row(): void
    {
        $player = $this->veteran();
        DB::table('users')->where('id', $player->id)->increment('money', 7);

        $this->artisan('players:reset', ['--write' => true])->assertSuccessful();

        $this->assertSame((int) config('shop.starting_money'), $player->fresh()->money);
        $this->assertSame($player->fresh()->money, (int) MoneyLedgerEntry::where('user_id', $player->id)->sum('delta'));
    }

    public function test_an_error_on_the_way_rolls_everything_back(): void
    {
        UserAchievement::factory()->create(['user_id' => $this->veteran()->id, 'source' => UserAchievement::SOURCE_ADMIN]);
        $this->mock(ScoreService::class)->shouldReceive('refresh')->andThrow(new RuntimeException('Broken on purpose.'));
        $before = $this->contents();

        $this->artisan('players:reset', ['--write' => true])->expectsOutputToContain('Nothing was written. Broken on purpose.')->assertFailed();

        $this->assertSame($before, $this->contents());
    }

    public function test_it_refuses_a_database_without_a_first_stage(): void
    {
        $this->first->delete();

        $this->artisan('players:reset', ['--write' => true])->expectsOutputToContain('Nothing was written. No stage 1')->assertFailed();
    }

    public function test_every_table_is_either_erased_set_to_zero_or_kept_on_purpose(): void
    {
        $tables = array_map(fn (string $table) => Str::afterLast($table, '.'), Schema::getTableListing());

        $known = [...self::ERASED, ...self::SET_TO_ZERO, ...self::KEPT];

        $this->assertSame([], array_values(array_diff($tables, $known)), 'Decide in PlayersResetService what a reset does with this table, then list it here.');
        $this->assertSame([], array_values(array_diff($known, $tables)));
    }
}
