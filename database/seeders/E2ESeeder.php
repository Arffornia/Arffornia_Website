<?php

namespace Database\Seeders;

use App\Cosmetics\Wardrobe;
use App\Models\CrashReport;
use App\Models\LauncherImage;
use App\Models\Milestone;
use App\Models\MilestoneRequirement;
use App\Models\News;
use App\Models\PendingReward;
use App\Models\ProblemReport;
use App\Models\Progression;
use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\Team;
use App\Models\User;
use App\Progression\ModelService;
use App\Progression\ProgressionStateService;
use App\Support\ReportStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Deterministic data for the Playwright end-to-end tests (e2e/).
 * No factories or Faker: values must not change between runs.
 */
class E2ESeeder extends Seeder
{
    public function run(): void
    {
        $this->call(TutorialFunnelFixtureSeeder::class);

        $stage = Stage::create([
            'number' => 1,
            'name' => 'Stage 1',
            'description' => 'First stage',
            'reward_progress_points' => 1000,
        ]);

        $players = [
            // milestones (of the 4 published ones) and delivered are what each one did themselves, for the home page boards.
            ['name' => 'E2E_Gold', 'uuid' => '00000000000000000000000000000001', 'progress_point' => 3000, 'day_streak' => 12, 'best_streak' => 21, 'milestones' => 2, 'delivered' => 640],
            ['name' => 'E2E_Silver', 'uuid' => '00000000000000000000000000000002', 'progress_point' => 2000, 'day_streak' => 7, 'best_streak' => 9, 'milestones' => 3, 'delivered' => 128],
            ['name' => 'E2E_Bronze', 'uuid' => '00000000000000000000000000000003', 'progress_point' => 1000, 'day_streak' => 2, 'best_streak' => 4, 'milestones' => 1, 'delivered' => 0],
            // Turned "appear in rankings" off: tops every board, shown on none.
            ['name' => 'E2E_Hidden', 'uuid' => '00000000000000000000000000000004', 'progress_point' => 0, 'day_streak' => 40, 'best_streak' => 40, 'milestones' => 4, 'delivered' => 9000, 'show_in_rankings' => false],
        ];

        $team = null;
        $boardMilestones = [];
        foreach ($players as $player) {
            $progression = Progression::create(['max_stage_id' => $stage->id, 'completed_milestones' => []]);
            $team ??= Team::create(['id' => '00000000-0000-0000-0000-0000000000aa', 'name' => 'Brass Works', 'progression_id' => $progression->id]);

            $user = new User;
            $user->forceFill([
                'name' => $player['name'],
                'uuid' => $player['uuid'],
                'progress_point' => $player['progress_point'],
                'money' => 500,
                'stage_id' => $stage->id,
                'day_streak' => $player['day_streak'],
                'best_streak' => $player['best_streak'],
                'grade' => 'citizen',
                'role' => 'user',
                'solo_progression_id' => $progression->id,
                'active_progression_id' => $progression->id,
                'team_id' => in_array($player['name'], ['E2E_Gold', 'E2E_Silver'], true) ? $team->id : null,
                'show_in_rankings' => $player['show_in_rankings'] ?? true,
            ])->save();

            $boardMilestones[] = [$progression->id, $player['uuid'], $player['milestones']];
            if ($player['delivered'] > 0) {
                DB::table('progression_events')->insert([
                    'progression_id' => $progression->id, 'type' => ProgressionStateService::EVENT_MODULE, 'event_id' => "e2e-delivery-{$player['uuid']}",
                    'payload' => json_encode(['item' => 'minecraft:iron_ingot', 'count' => $player['delivered']]), 'actor' => $player['uuid'], 'occurred_at' => '2026-11-20 20:00:00',
                ]);
            }
        }

        // A path on one profile. Written directly: picking it through PathProgress would also queue its kits.
        Artisan::call('cosmetics:seed-catalogue');
        Artisan::call('paths:seed-quests');
        $gold = User::where('name', 'E2E_Gold')->sole();
        $gold->forceFill(['active_path' => 'workshop'])->save();
        DB::table('player_paths')->insert(['user_id' => $gold->id, 'path' => 'workshop', 'xp' => 250, 'level' => 2, 'created_at' => now(), 'updated_at' => now()]);

        // A wardrobe with the two cosmetics of those levels, and looks with a picture or a second choice. E2E_Bronze owns nothing.
        $wardrobe = app(Wardrobe::class);
        foreach (['title/tinkerer', 'hat/flip_welding_mask', 'title/night_owl', 'name_colour/copper', 'hat/hard_hat', 'pet/robot_fox'] as $cosmetic) {
            $wardrobe->grant($gold, "arffornia:$cosmetic", 'admin');
        }
        $wardrobe->equip($gold, 'title', 'arffornia:title/tinkerer');

        // Admin for the editor journeys; logs in through the testing-only route (routes/web.php, E2E_LOGIN).
        $adminProgression = Progression::create(['max_stage_id' => $stage->id, 'completed_milestones' => []]);
        $admin = User::create([
            'name' => 'E2E_Admin',
            'uuid' => '00000000000000000000000000000009',
            'progress_point' => 0,
            'money' => 0,
            'stage_id' => $stage->id,
            'day_streak' => 0,
            'grade' => 'citizen',
            'role' => 'user,admin',
            'solo_progression_id' => $adminProgression->id,
            'active_progression_id' => $adminProgression->id,
        ]);

        // A log long enough to scroll: the crash page must open on its last lines.
        CrashReport::create([
            'user_id' => $admin->id,
            'environment' => 'staging',
            'launcher_version' => '0.1.15',
            'exit_code' => 255,
            'comment' => 'E2E crash comment',
            'first_exception' => 'java.lang.Throwable: Manually triggered debug crash',
            'crash_report' => "---- Minecraft Crash Report ----\nDescription: Manually triggered debug crash\n\njava.lang.Throwable: Manually triggered debug crash\n"
                .implode("\n", array_map(fn ($i) => "\tat e2e.Frame.call{$i}(Frame.java:{$i})", range(1, 120)))."\nE2E crash file last line",
            'latest_log' => implode("\n", array_map(fn ($i) => "[21:00:00] [Render thread/INFO]: E2E log line {$i}", range(1, 400)))."\nE2E log last line",
        ]);

        ProblemReport::create([
            'report_uuid' => '00000000-0000-4000-8000-000000000001',
            'user_id' => $admin->id,
            'player_uuid' => $admin->uuid,
            'message' => 'My Smelter stopped in the middle of a batch and never starts again, even after I broke the controller.',
            'context' => [
                'dimension' => 'minecraft:overworld', 'x' => 120, 'y' => 64, 'z' => -310,
                'held_item' => 'arffornia:wrench', 'target_block' => 'arffornia:smelter', 'target_position' => '121 64 -310',
                'machine_state' => 'formed=true, progress=0/200, energy=12000/64000', 'goal' => 'arffornia:first_alloy',
                'server_mod_version' => '0.1.8', 'client_mod_version' => '0.1.8', 'launcher_version' => '5.2.0-beta.7',
                'language' => 'fr_fr', 'fps' => 58, 'memory_used_mb' => 3100, 'memory_max_mb' => 6144,
            ],
            'error_lines' => '[21:00:01] [Render thread/ERROR]: E2E error line',
            'screenshot' => base64_encode((string) file_get_contents(public_path('images/screenshots1920x1080/caveBg1920x1080.jpg'))),
        ]);

        // What a player reads back on /reports: one report settled with an answer, one still open.
        $gold = User::where('name', 'E2E_Gold')->sole();
        (new ProblemReport)->forceFill([
            'report_uuid' => '00000000-0000-4000-8000-000000000002', 'user_id' => $gold->id, 'player_uuid' => $gold->uuid,
            'message' => 'The Assembler takes my iron plates but never makes a frame.', 'context' => [],
            'status' => ReportStatus::Fixed, 'staff_reply' => 'Fixed in today’s update: break the Assembler and place it again. Thank you!',
        ])->save();
        (new CrashReport)->forceFill([
            'user_id' => $gold->id, 'environment' => 'staging', 'comment' => 'It closed when I opened the map.',
            'latest_log' => 'E2E player log', 'status' => ReportStatus::InProgress,
        ])->save();

        $news = new News;
        $news->forceFill([
            'title' => 'E2E news title',
            'title_fr' => 'Titre de l\'actualité E2E',
            'content' => '<p>E2E news content</p>',
            'content_fr' => '<p>Contenu de l\'actualité E2E</p>',
            'imgUrl' => 'images/screenshots1920x1080/old_spawn.png',
        ])->save();

        foreach ([
            ['A calmer start for new players', 'Un début plus calme pour les nouveaux', '<p>The first stage now asks for fewer parts.</p>', '<p>La première étape demande moins de pièces.</p>', 'images/screenshots1920x1080/caveBg1920x1080.jpg', '2026-11-18 18:00:00'],
            ['Streak crates are back', 'Le retour des coffres de série', '<p>Drop by every day for a key.</p>', '<p>Passe chaque jour pour gagner une clé.</p>', 'images/screenshots1920x1080/old_spawn.png', '2026-11-15 18:00:00'],
        ] as [$title, $titleFr, $content, $contentFr, $image, $date]) {
            (new News)->forceFill(['title' => $title, 'title_fr' => $titleFr, 'content' => $content, 'content_fr' => $contentFr, 'imgUrl' => $image, 'created_at' => $date, 'updated_at' => $date])->save();
        }

        foreach (['old_spawn.png', 'caveBg1920x1080.jpg'] as $file) {
            LauncherImage::create(['path' => 'images/screenshots1920x1080/'.$file, 'in_prod' => true, 'player_name' => 'E2E_Gold']);
        }

        ShopItem::create([
            'slug' => 'e2e-team-cake',
            'name' => 'E2E Team cake',
            'name_fr' => 'Gâteau d’équipe E2E',
            'description' => 'A cake to share',
            'description_fr' => 'Un gâteau à partager',
            'img_url' => '/icons/128/minecraft/cake.png',
            'category_id' => 1,
            'real_price' => 100,
            'promo_price' => 0,
            'is_unique' => false,
            'commands' => ['give {player} minecraft:cake 1'],
            'contents' => [['type' => 'item', 'item' => 'minecraft:cake', 'count' => 1]],
        ]);

        $keys = $this->profile($stage, $team);

        // Keys of the published tree, since only those count. Gold already did First Power and keeps Hot Metal next.
        $order = [$keys['First Power'], $keys['Kinetic Basics'], $keys['Hot Metal'], $keys['Brass Age']];
        foreach ($boardMilestones as [$progressionId, $uuid, $count]) {
            $done = DB::table('progression_milestones')->where('progression_id', $progressionId)->pluck('milestone_key')->all();
            foreach (array_slice(array_values(array_diff($order, $done)), 0, $count - count($done)) as $key) {
                DB::table('progression_milestones')->insert(['progression_id' => $progressionId, 'milestone_key' => $key, 'completed_at' => '2026-11-20 20:00:00', 'completed_by' => $uuid]);
            }
        }

        DemoAchievements::seed(User::whereIn('uuid', array_keys(DemoAchievements::UNLOCKS))->pluck('id', 'uuid')->all());
    }

    /**
     * A published progression and a lived-in E2E_Gold for the profile page: next milestones, a
     * Space Elevator delivery, recent events, six months of playtime, waiting keys and a live streak.
     * E2E_Teammate shares Gold's progression (the team member's view); E2E_Silver hides when it is online.
     */
    /** @return array<string, string> milestone keys of the published snapshot by English name */
    private function profile(Stage $stage, Team $team): array
    {
        // Published, then taken back out of the editable tables: the editor journeys start from empty tables.
        $stage->refresh();
        [$module, $threshold] = [$stage->module, $stage->threshold];
        $stage->forceFill(['threshold' => 0.8, 'module' => [['item' => 'arffornia:machine_casing', 'count' => 64]]])->save();
        $milestones = [];
        foreach ([
            ['First Power', 'Première énergie', [['create:water_wheel', 1]]],
            ['Hot Metal', 'Métal chaud', [['minecraft:bricks', 32], ['minecraft:iron_ingot', 16]]],
            ['Kinetic Basics', 'Bases cinétiques', [['create:andesite_alloy', 24]]],
            ['Brass Age', 'L’âge du laiton', [['create:brass_ingot', 32]]],
        ] as $index => [$name, $nameFr, $requirements]) {
            $milestone = Milestone::create([
                'name' => $name, 'name_fr' => $nameFr, 'description' => $name, 'stage_id' => $stage->id,
                'reward_progress_points' => 10, 'icon_type' => 'tech', 'x' => $index, 'y' => 0,
            ]);
            foreach ($requirements as [$item, $amount]) {
                MilestoneRequirement::create(['milestone_id' => $milestone->id, 'item_id' => $item, 'display_name' => $item, 'amount' => $amount]);
            }
            $milestones[$name] = $milestone->key;
        }
        if (app(ModelService::class)->publish(null, 'E2E seed', true)['snapshot'] === null) {
            throw new \RuntimeException('E2E seed: the profile snapshot did not publish');
        }
        MilestoneRequirement::query()->delete();
        Milestone::query()->delete();
        $stage->forceFill(['module' => $module, 'threshold' => $threshold])->save();

        $gold = User::where('name', 'E2E_Gold')->first();
        $progressionId = $gold->active_progression_id;
        $at = Carbon::now()->subHours(3);
        DB::table('progression_milestones')->insert(['progression_id' => $progressionId, 'milestone_key' => $milestones['First Power'], 'completed_at' => $at->copy()->subDay(), 'completed_by' => $gold->uuid]);
        DB::table('progression_deliveries')->insert(['progression_id' => $progressionId, 'stage_number' => 1, 'item' => 'arffornia:machine_casing', 'count' => 40]);
        DB::table('progression_events')->insert([
            ['progression_id' => $progressionId, 'type' => ProgressionStateService::EVENT_MILESTONE, 'event_id' => 'e2e-gold-power', 'milestone_key' => $milestones['First Power'],
                'payload' => null, 'actor' => $gold->uuid, 'occurred_at' => $at->copy()->subDay()],
            ['progression_id' => $progressionId, 'type' => ProgressionStateService::EVENT_MODULE, 'event_id' => 'e2e-gold-casing', 'milestone_key' => null,
                'payload' => json_encode(['item' => 'arffornia:machine_casing', 'count' => 40]), 'actor' => $gold->uuid, 'occurred_at' => $at],
        ]);

        $gold->forceFill(['last_connexion' => Carbon::now()->subMinutes(2), 'last_streak_date' => Carbon::now((string) config('rewards.streak.timezone'))->subDay()->toDateString()])->save();
        User::where('name', 'E2E_Silver')->update(['show_online' => false, 'last_connexion' => Carbon::now()->subMinute()]);

        // A fixed weekly rhythm, so the heatmap looks the same every run.
        $rows = [];
        for ($day = 0; $day < 182; $day++) {
            $minutes = [0, 25, 0, 90, 150, 0, 40][$day % 7] * (($day % 23) < 4 ? 0 : 1) + ($day < 30 ? 30 : 0);
            if ($minutes > 0) {
                $rows[] = ['user_id' => $gold->id, 'day' => Carbon::today()->subDays($day)->toDateString(), 'seconds' => $minutes * 60];
            }
        }
        DB::table('player_playtime')->insert($rows);

        PendingReward::create([
            'user_id' => $gold->id, 'commands' => null, 'status' => PendingReward::STATUS_PENDING, 'source' => PendingReward::SOURCE_STREAK,
            'contents' => [['type' => 'key', 'crate' => 'arffornia:streak', 'count' => 3]],
        ]);

        $teammate = new User;
        $teammate->forceFill([
            'name' => 'E2E_Teammate', 'uuid' => '00000000000000000000000000000005', 'progress_point' => 0, 'money' => 0, 'stage_id' => $stage->id,
            'day_streak' => 0, 'grade' => 'citizen', 'role' => 'user', 'solo_progression_id' => $progressionId, 'active_progression_id' => $progressionId,
            'team_id' => $team->id, 'show_in_rankings' => false,
        ])->save();

        return $milestones;
    }
}
