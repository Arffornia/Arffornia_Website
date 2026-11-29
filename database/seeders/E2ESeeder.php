<?php

namespace Database\Seeders;

use App\Models\LauncherImage;
use App\Models\News;
use App\Models\Progression;
use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\Team;
use App\Models\User;
use App\Progression\ProgressionStateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Seeder;

/**
 * Deterministic data for the Playwright end-to-end tests (e2e/).
 * No factories or Faker: values must not change between runs.
 */
class E2ESeeder extends Seeder
{
    public function run(): void
    {
        $stage = Stage::create([
            'number' => 1,
            'name' => 'Stage 1',
            'description' => 'First stage',
            'reward_progress_points' => 1000,
        ]);

        $players = [
            // milestones and delivered are what each one did themselves, for the home page boards.
            ['name' => 'E2E_Gold', 'uuid' => '00000000000000000000000000000001', 'progress_point' => 3000, 'day_streak' => 12, 'best_streak' => 21, 'milestones' => 3, 'delivered' => 640],
            ['name' => 'E2E_Silver', 'uuid' => '00000000000000000000000000000002', 'progress_point' => 2000, 'day_streak' => 7, 'best_streak' => 9, 'milestones' => 5, 'delivered' => 128],
            ['name' => 'E2E_Bronze', 'uuid' => '00000000000000000000000000000003', 'progress_point' => 1000, 'day_streak' => 2, 'best_streak' => 4, 'milestones' => 1, 'delivered' => 0],
            // Turned "appear in rankings" off: tops every board, shown on none.
            ['name' => 'E2E_Hidden', 'uuid' => '00000000000000000000000000000004', 'progress_point' => 0, 'day_streak' => 40, 'best_streak' => 40, 'milestones' => 9, 'delivered' => 9000, 'show_in_rankings' => false],
        ];

        $team = null;
        foreach ($players as $player) {
            $progression = Progression::create(['max_stage_id' => $stage->id, 'completed_milestones' => []]);
            $team ??= Team::create(['id' => '00000000-0000-0000-0000-0000000000aa', 'name' => 'Brass Works', 'progression_id' => $progression->id]);

            $user = new User();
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

            for ($i = 1; $i <= $player['milestones']; $i++) {
                DB::table('progression_milestones')->insert(['progression_id' => $progression->id, 'milestone_key' => "e2e:milestone_{$i}", 'completed_at' => '2026-11-20 20:00:00', 'completed_by' => $player['uuid']]);
            }
            if ($player['delivered'] > 0) {
                DB::table('progression_events')->insert([
                    'progression_id' => $progression->id, 'type' => ProgressionStateService::EVENT_MODULE, 'event_id' => "e2e-delivery-{$player['uuid']}",
                    'payload' => json_encode(['item' => 'minecraft:iron_ingot', 'count' => $player['delivered']]), 'actor' => $player['uuid'], 'occurred_at' => '2026-11-20 20:00:00',
                ]);
            }
        }

        // Admin for the editor journeys; logs in through the testing-only route (routes/web.php, E2E_LOGIN).
        $adminProgression = Progression::create(['max_stage_id' => $stage->id, 'completed_milestones' => []]);
        User::create([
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

        $news = new News();
        $news->forceFill([
            'title' => 'E2E news title',
            'title_fr' => 'Titre de l\'actualité E2E',
            'content' => '<p>E2E news content</p>',
            'content_fr' => '<p>Contenu de l\'actualité E2E</p>',
            'imgUrl' => 'images/screenshots1920x1080/old_spawn.png',
        ])->save();

        foreach ([
            ['A calmer start for new players', 'Un début plus calme pour les nouveaux', '<p>The first stage now asks for fewer parts.</p>', '<p>Le premier palier demande moins de pièces.</p>', 'images/screenshots1920x1080/caveBg1920x1080.jpg', '2026-11-18 18:00:00'],
            ['Streak crates are back', 'Le retour des caisses de série', '<p>Drop by every day for a key.</p>', '<p>Passe chaque jour pour gagner une clé.</p>', 'images/screenshots1920x1080/old_spawn.png', '2026-11-15 18:00:00'],
        ] as [$title, $titleFr, $content, $contentFr, $image, $date]) {
            (new News())->forceFill(['title' => $title, 'title_fr' => $titleFr, 'content' => $content, 'content_fr' => $contentFr, 'imgUrl' => $image, 'created_at' => $date, 'updated_at' => $date])->save();
        }

        foreach (['old_spawn.png', 'caveBg1920x1080.jpg'] as $file) {
            LauncherImage::create(['path' => 'images/screenshots1920x1080/' . $file, 'in_prod' => true, 'player_name' => 'E2E_Gold']);
        }

        ShopItem::create([
            'name' => 'E2E Diamond pack',
            'name_fr' => 'Pack de diamants E2E',
            'description' => 'Some diamonds',
            'description_fr' => 'Quelques diamants',
            'img_url' => 'images/shop_items/meka_icon.png',
            'category_id' => 1,
            'real_price' => 100,
            'promo_price' => 0,
            'is_unique' => false,
            'commands' => ['give {player} minecraft:diamond 1'],
            'contents' => [['type' => 'item', 'item' => 'minecraft:diamond', 'count' => 1]],
        ]);
    }
}
