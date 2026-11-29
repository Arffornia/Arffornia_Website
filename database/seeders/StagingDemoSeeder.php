<?php

namespace Database\Seeders;

use App\Services\HomeService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Turns the E2ESeeder players on a demo instance (staging) into believable ones: Minecraft-style names and the
 * UUIDs of real accounts, so their skins render. The Playwright suite keeps the E2E names, it seeds its own
 * database. Run it after the E2E seed: `php artisan db:seed --class='Database\Seeders\StagingDemoSeeder' --force`.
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

            DB::table('news')->where('title', 'E2E news title')->update([
                'title' => 'The doors are open', 'title_fr' => 'Les portes sont ouvertes',
                'content' => '<p>Season 5 is live: grab the launcher and come build.</p>', 'content_fr' => '<p>La saison 5 est lancée : prends le launcher et viens construire.</p>',
            ]);
            DB::table('shop_items')->where('name', 'E2E Diamond pack')->update(['name' => 'Diamond pack', 'name_fr' => 'Pack de diamants']);
        });

        cache()->forget(HomeService::RANKINGS_CACHE_KEY);
    }
}
