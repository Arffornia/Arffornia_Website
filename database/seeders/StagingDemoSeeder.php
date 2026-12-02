<?php

namespace Database\Seeders;

use App\Progression\ProgressionStateService;
use App\Services\HomeService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Turns the E2ESeeder players on a demo instance (staging) into believable ones: Minecraft-style names and the
 * UUIDs of real accounts, so their skins render, and the three ranked ones an activity on the published tree, so
 * every home board has a podium. The Playwright suite keeps the E2E names, it seeds its own database. Run it after the E2E seed: `php artisan db:seed --class='Database\Seeders\StagingDemoSeeder' --force`.
 * It only touches rows carrying the fixed E2E UUIDs, so it is a no-op anywhere else and safe to run twice.
 */
class StagingDemoSeeder extends Seeder
{
    /** E2E UUID => [demo name, UUID of an account whose skin we borrow]. */
    public const PLAYERS = [
        '00000000000000000000000000000001' => ['Brassworth', '61699b2ed3274a019f1e0ea8c3f06bc6'],
        '00000000000000000000000000000002' => ['LunaForge', '6a085b2c19fb4986b453231aa942bbec'],
        '00000000000000000000000000000003' => ['TinkerNox', '1c0945aa6853492593f292d3c1693f20'],
        '00000000000000000000000000000004' => ['QuietCog', 'b9583ca43e64488a9c8c4ab27e482255'],
        '00000000000000000000000000000005' => ['RivetRose', '13655ac1584d4785b227650308195121'],
        '00000000000000000000000000000009' => ['GearWarden', 'e6b5c088068044df9e1b9bf11792291b'],
    ];

    /**
     * Demo name => what they did. Milestones are the first ones of the published tree, in stage order; deliveries go
     * to the first stage's Space Elevator module and stay under what it asks, so nobody's stage changes.
     * Different leaders per board, so the podium carousel does not show the same three in the same order.
     */
    public const ACTIVITY = [
        'Brassworth' => ['progress_point' => 3000, 'day_streak' => 12, 'best_streak' => 21, 'milestones' => 5, 'delivered' => [0.42, 0.31]],
        'LunaForge' => ['progress_point' => 2000, 'day_streak' => 7, 'best_streak' => 9, 'milestones' => 6, 'delivered' => [0.12, 0.2, 0.08]],
        'TinkerNox' => ['progress_point' => 1000, 'day_streak' => 2, 'best_streak' => 4, 'milestones' => 3, 'delivered' => [0.66]],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('StagingDemoSeeder is for demo instances, not production.');
        }

        DB::transaction(function () {
            foreach (self::PLAYERS as $e2eUuid => [$name, $uuid]) {
                $user = DB::table('users')->where('uuid', $e2eUuid)->first();
                if ($user === null) {
                    continue;
                }
                DB::table('users')->where('id', $user->id)->update(['name' => $name, 'uuid' => $uuid]);
                DB::table('progression_milestones')->where('completed_by', $e2eUuid)->update(['completed_by' => $uuid]);
                DB::table('progression_events')->where('actor', $e2eUuid)->update(['actor' => $uuid]);
                DB::table('launcher_images')->where('player_name', $user->name)->update(['player_name' => $name]);
            }

            $this->activity();

            // The players already carry their demo UUID here: map them back to the E2E roles the badge plan uses.
            $ids = [];
            foreach (self::PLAYERS as $e2eUuid => [, $uuid]) {
                $id = DB::table('users')->where('uuid', $uuid)->value('id');
                if ($id !== null) {
                    $ids[$e2eUuid] = (int) $id;
                }
            }
            DemoAchievements::seed($ids);

            DB::table('news')->where('title', 'E2E news title')->update([
                'title' => 'The doors are open', 'title_fr' => 'Les portes sont ouvertes',
                'content' => '<p>Season 5 is live: grab the launcher and come build.</p>', 'content_fr' => '<p>La saison 5 est lancée : prends le launcher et viens construire.</p>',
            ]);
            DB::table('shop_items')->where('name', 'E2E Diamond pack')->update(['name' => 'Diamond pack', 'name_fr' => 'Pack de diamants']);
        });

        cache()->forget(HomeService::RANKINGS_CACHE_KEY);
    }

    /**
     * Since only keys of the current snapshot count (#223), milestones are re-keyed on every run: a new publish
     * that renamed them just needs this seeder again.
     */
    private function activity(): void
    {
        $snapshot = app(ProgressionStateService::class)->snapshot();
        if ($snapshot === null) {
            return;
        }
        $keys = array_merge(...array_values(array_map(fn (int $stage) => $snapshot->milestonesByStage[$stage] ?? [], array_keys($snapshot->stages))));
        $stage = $snapshot->firstStage();
        $module = $snapshot->stages[$stage]['module'] ?? [];
        if ($module === []) {
            $module = [['item' => 'minecraft:iron_ingot', 'count' => 1000]];
        }
        $demoUuids = array_column(self::PLAYERS, 1, 0);
        $now = Carbon::now();

        foreach (self::ACTIVITY as $name => $activity) {
            $user = DB::table('users')->where('uuid', $demoUuids[$name])->first();
            if ($user === null || $user->active_progression_id === null) {
                continue;
            }
            $progressionId = $user->active_progression_id;
            DB::table('users')->where('id', $user->id)->update([
                'progress_point' => $activity['progress_point'],
                'day_streak' => $activity['day_streak'],
                'best_streak' => $activity['best_streak'],
                'last_streak_date' => $now->copy()->subDay()->toDateString(),
            ]);

            DB::table('progression_milestones')->where('progression_id', $progressionId)->whereNotIn('milestone_key', $keys)->delete();
            foreach (array_slice($keys, 0, $activity['milestones']) as $i => $key) {
                $at = $now->copy()->subDays($activity['milestones'] - $i)->setTime(20, 15 + $i);
                DB::table('progression_milestones')->updateOrInsert(
                    ['progression_id' => $progressionId, 'milestone_key' => $key],
                    ['completed_at' => $at, 'completed_by' => $user->uuid],
                );
                DB::table('progression_events')->updateOrInsert(
                    ['progression_id' => $progressionId, 'event_id' => "demo-milestone-{$user->uuid}-{$i}"],
                    ['type' => ProgressionStateService::EVENT_MILESTONE, 'milestone_key' => $key, 'payload' => null, 'actor' => $user->uuid,
                        'snapshot_version' => $snapshot->version, 'occurred_at' => $at, 'created_at' => $at],
                );
            }

            foreach ($activity['delivered'] as $i => $share) {
                $item = $module[$i % count($module)];
                $count = (int) (round($item['count'] * $share / 16) * 16);
                $at = $now->copy()->subHours(30 - 7 * $i);
                DB::table('progression_events')->updateOrInsert(
                    ['progression_id' => $progressionId, 'event_id' => "demo-delivery-{$user->uuid}-{$i}"],
                    ['type' => ProgressionStateService::EVENT_MODULE, 'milestone_key' => null, 'stage_number' => $stage,
                        'payload' => json_encode(['item' => $item['item'], 'count' => $count]), 'actor' => $user->uuid,
                        'snapshot_version' => $snapshot->version, 'occurred_at' => $at, 'created_at' => $at],
                );
                DB::table('progression_deliveries')->updateOrInsert(
                    ['progression_id' => $progressionId, 'stage_number' => $stage, 'item' => $item['item']],
                    ['count' => $count],
                );
            }
        }
    }
}
