<?php

namespace Database\Seeders;

use App\Models\LauncherImage;
use App\Models\News;
use App\Models\Progression;
use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\User;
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
            ['name' => 'E2E_Gold', 'uuid' => '00000000000000000000000000000001', 'progress_point' => 3000],
            ['name' => 'E2E_Silver', 'uuid' => '00000000000000000000000000000002', 'progress_point' => 2000],
            ['name' => 'E2E_Bronze', 'uuid' => '00000000000000000000000000000003', 'progress_point' => 1000],
        ];

        foreach ($players as $player) {
            $progression = Progression::create(['max_stage_id' => $stage->id, 'completed_milestones' => []]);

            User::create($player + [
                'money' => 500,
                'stage_id' => $stage->id,
                'day_streak' => 0,
                'grade' => 'citizen',
                'role' => 'user',
                'solo_progression_id' => $progression->id,
                'active_progression_id' => $progression->id,
            ]);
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
