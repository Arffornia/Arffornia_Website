<?php

namespace App\Opening;

use App\Models\Achievement;
use App\Models\Cosmetic;
use App\Models\LauncherImage;
use App\Models\News;
use App\Models\PathQuest;
use App\Models\ServiceAccount;
use App\Models\ShopItem;
use App\Models\Stage;
use App\Models\User;
use App\Paths\PathCatalogue;
use App\Paths\PathProgress;
use App\Progression\SnapshotStore;
use App\Rewards\CrateCatalog;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * Everything a website needs in its database and settings before the first player joins. The list was made by walking a
 * first evening on an empty database: each check is something that failed or showed an empty page there. Read only.
 */
class OpeningCheck
{
    /** Roles the game server's account needs, all on the same account: the mod signs in once. */
    private const GAME_SERVER_ROLES = ['progression_editor', 'user_editor', 'team_editor', 'reward_service'];

    private const SCHEDULER_LATE_SECONDS = 300;

    /** Crates the mod has and the shop preview file leaves out. */
    private const MOD_ONLY_CRATES = ['arffornia:stage'];

    /** The posts of DatabaseSeeder. */
    private const TEST_POSTS = ['A wonderful article 1!', 'Another wonderful article 2!', 'A very long title to see how it looks 3', 'I am short 4'];

    public const SEED = 'php artisan opening:check --seed';

    public function __construct(
        private readonly Migrator $migrator,
        private readonly SnapshotStore $snapshots,
        private readonly PathCatalogue $paths,
        private readonly PathProgress $progress,
        private readonly CrateCatalog $crates,
    ) {}

    /** @return list<OpeningFinding> */
    public function run(): array
    {
        $tables = $this->tables();
        if ($tables->status !== OpeningFinding::OK) {
            return [$tables];
        }

        return [
            $tables,
            $this->gameServerAccount(),
            ...$this->goals(),
            $this->cosmetics(),
            $this->lostCosmetics(),
            $this->quests(),
            $this->achievements(),
            $this->kits(),
            $this->admin(),
            ...$this->settings(),
            $this->news(),
            $this->launcherImages(),
            $this->shop(),
            $this->scheduler(),
            $this->startedPlayers(),
        ];
    }

    private function tables(): OpeningFinding
    {
        $fix = 'php artisan migrate --force';
        if (! $this->migrator->repositoryExists()) {
            return OpeningFinding::error('tables', 'The database is empty: no table exists. Nothing else can be checked.', $fix);
        }
        $files = array_keys($this->migrator->getMigrationFiles([database_path('migrations'), ...$this->migrator->paths()]));
        $pending = array_diff($files, $this->migrator->getRepository()->getRan());

        return $pending === []
            ? OpeningFinding::ok('tables', 'Every table is up to date.')
            : OpeningFinding::error('tables', count($pending).' database updates were not applied. Nothing else can be checked.', $fix);
    }

    private function gameServerAccount(): OpeningFinding
    {
        $accounts = ServiceAccount::all();
        if ($accounts->contains(fn (ServiceAccount $account) => $account->hasAllRoles(self::GAME_SERVER_ROLES))) {
            return OpeningFinding::ok('game server account', 'The game server has an account with every role it needs.');
        }

        return OpeningFinding::error('game server account',
            'No account lets the game server sign in: nobody gets goals, paths or rewards in game.',
            'set SVC_ACCOUNT_MINECRAFT_NAME, _CLIENT_ID, _CLIENT_SECRET and _ROLES='.implode(',', self::GAME_SERVER_ROLES).', then php artisan app:sync-service-accounts');
    }

    /** @return list<OpeningFinding> */
    private function goals(): array
    {
        $fix = 'php artisan progression:import-draft <graph.json>, then php artisan progression:publish-draft --note="private beta" --allow-production';
        $findings = [Stage::where('number', 1)->exists()
            ? OpeningFinding::ok('stage 1', 'Stage 1 exists.')
            : OpeningFinding::error('stage 1', 'Stage 1 does not exist: no player account can be created, on the site or in game.', $fix)];

        $snapshot = $this->snapshots->current();
        if ($snapshot === null) {
            return [...$findings, OpeningFinding::error('goals', 'No goal is published: the progression is empty and no recipe is locked.', $fix)];
        }

        $asked = PathQuest::where('status', PathQuest::STATUS_PUBLISHED)->get()
            ->flatMap(fn (PathQuest $quest) => $quest->forPack()['criteria']['conditions'] ?? [])
            ->where('type', 'team_has')->pluck('milestone')->unique()->values();
        $unknown = $asked->reject(fn (string $goal) => isset($snapshot->milestones[$goal]));
        $count = count($snapshot->milestones);
        $pack = config('site.pack');

        return [...$findings, $unknown->isEmpty()
            ? OpeningFinding::ok('goals', "{$count} goals in ".count($snapshot->stages)." stages are published (version {$snapshot->version}).")
            : OpeningFinding::error('goals',
                "The {$count} published goals are not those of the pack {$pack}: {$unknown->count()} goals its quests wait for do not exist, like {$unknown->first()}. Those quests never open.",
                $fix)];
    }

    private function cosmetics(): OpeningFinding
    {
        $missing = array_diff(array_column($this->catalogueFile('cosmetics/catalogue.json', 'cosmetics'), 'key'), Cosmetic::pluck('key')->all());
        if ($missing !== []) {
            return OpeningFinding::error('cosmetics', count($missing).' cosmetics are not loaded, like '.reset($missing).'. A player who chooses a path does not get theirs.', self::SEED);
        }
        $given = collect($this->paths->paths())->flatMap(fn (array $path) => array_merge(...array_column($path['levels'], 'cosmetics')))->unique()->values()->all();
        $notGivable = Cosmetic::notGivable($given);

        return $notGivable === []
            ? OpeningFinding::ok('cosmetics', Cosmetic::count().' cosmetics are loaded, those of every path included.')
            : OpeningFinding::error('cosmetics', 'A path gives cosmetics that are still drafts or unknown: '.implode(', ', $notGivable).'.', 'publish them in resources/cosmetics/catalogue.json with a higher asset_version, then '.self::SEED);
    }

    private function lostCosmetics(): OpeningFinding
    {
        $players = count(array_unique(array_column($this->progress->missingCosmetics(), 'user_id')));

        return $players === 0
            ? OpeningFinding::ok('path cosmetics', 'Every player has the cosmetics of the path levels they reached.')
            : OpeningFinding::error('path cosmetics', "{$players} players reached a path level without receiving its cosmetics.", self::SEED);
    }

    private function quests(): OpeningFinding
    {
        $missing = $this->outdated('paths/quests.json', 'quests', 'key', PathQuest::pluck('version', 'key')->all());

        return $missing === 0
            ? OpeningFinding::ok('quests', PathQuest::where('status', PathQuest::STATUS_PUBLISHED)->count().' path quests are open to players.')
            : OpeningFinding::error('quests', "{$missing} path quests are missing or out of date: paths have nothing to do, or an old version of it.", self::SEED);
    }

    private function achievements(): OpeningFinding
    {
        $missing = $this->outdated('achievements/catalogue.json', 'achievements', 'id', Achievement::pluck('version', 'id')->all());

        return $missing === 0
            ? OpeningFinding::ok('achievements', Achievement::where('status', Achievement::PUBLISHED)->count().' achievements are published.')
            : OpeningFinding::error('achievements', "{$missing} achievements are missing or out of date: players earn no badge for them.", self::SEED);
    }

    /** Kits are files of the site, so a problem here is fixed by a new version of it. */
    private function kits(): OpeningFinding
    {
        $ids = collect($this->paths->paths())->flatMap(fn (array $path) => array_column($path['levels'], 'kit'))->push('tutorial_end')->unique();
        $crates = [...array_column($this->crates->all(), 'id'), ...self::MOD_ONLY_CRATES];
        $cycle = config('rewards.streak.cycle');
        $contents = [...$cycle['daily'], ...array_merge(...array_column($cycle['bonuses'], 'contents'))];
        $problems = [];
        foreach ($ids as $id) {
            try {
                array_push($contents, ...$this->paths->kit($id)['contents']);
            } catch (ValidationException|\JsonException|\ErrorException $e) {
                $problems[] = "kit {$id} cannot be read ({$e->getMessage()})";
            }
        }
        foreach (array_unique(array_column(array_filter($contents, fn (array $entry) => $entry['type'] === 'key'), 'crate')) as $crate) {
            if (! in_array($crate, $crates, true)) {
                $problems[] = "a key opens the unknown crate {$crate}";
            }
        }

        return $problems === []
            ? OpeningFinding::ok('kits and keys', "{$ids->count()} kits can be given, and every key has its crate.")
            : OpeningFinding::error('kits and keys', ucfirst(implode('; ', $problems)).'.', 'correct resources/kits or resources/crates/crates.json, then release the site');
    }

    private function admin(): OpeningFinding
    {
        return User::where('role', 'like', '%admin%')->get()->contains(fn (User $user) => $user->hasRole('admin'))
            ? OpeningFinding::ok('admin', 'At least one account is admin.')
            : OpeningFinding::error('admin', 'No account is admin: nobody can publish news or read the reports of players.',
                'sign in on the site once, then php artisan tinker --execute="App\Models\User::where(\'name\', \'<your name>\')->update([\'role\' => \'admin\']);"');
    }

    /** @return list<OpeningFinding> */
    private function settings(): array
    {
        $pack = (string) config('site.pack');
        $wrong = array_filter([
            array_key_exists($pack, File::json(resource_path('mods.json'))['packs']) ? null
                : OpeningFinding::error('settings', "SITE_PACK names the pack {$pack}, which the site does not know.", 'set SITE_PACK to the production entry of config/packs.json in Arffornia_Provisioning'),
            config('progression.source') === 'api' ? null
                : OpeningFinding::error('settings', 'The progression page shows demo data, not the real goals.', 'remove PROGRESSION_SOURCE'),
            config('progression.allow_reset') && app()->environment('production')
                ? OpeningFinding::error('settings', 'The game server may erase the progression of a player.', 'remove PROGRESSION_ALLOW_RESET') : null,
            config('site.private_beta') ? null
                : OpeningFinding::warning('settings', 'The site says the server is open to everyone and the vote is open.', 'set SITE_PRIVATE_BETA=true while the beta is private'),
            config('rewards.streak.as_keys') ? null
                : OpeningFinding::warning('settings', 'The daily gift is an old lucky box, not a crate key as the game explains.', 'set REWARDS_STREAK_AS_KEYS=true once the crates stand at spawn'),
        ]);

        return $wrong === [] ? [OpeningFinding::ok('settings', "The settings fit a private beta on the pack {$pack}.")] : array_values($wrong);
    }

    private function news(): OpeningFinding
    {
        $fix = 'write one in /admin/news';
        if (! News::exists()) {
            return OpeningFinding::warning('news', 'There is no news: the news page, the launcher and the in-game menu show an empty list.', $fix);
        }
        $tests = News::whereIn('title', self::TEST_POSTS)->count();
        if ($tests > 0) {
            return OpeningFinding::warning('news', "{$tests} test posts are still online.", 'delete them in /admin/news');
        }
        $untranslated = News::where(fn ($q) => $q->whereNull('title_fr')->orWhere('title_fr', '')->orWhereNull('content_fr')->orWhere('content_fr', ''))->count();

        return $untranslated === 0
            ? OpeningFinding::ok('news', News::count().' news posts, all in English and French.')
            : OpeningFinding::warning('news', "{$untranslated} news posts have no French text.", 'complete them in /admin/news');
    }

    private function launcherImages(): OpeningFinding
    {
        return LauncherImage::where('in_prod', true)->exists()
            ? OpeningFinding::ok('launcher images', LauncherImage::where('in_prod', true)->count().' images are shown in the launcher.')
            : OpeningFinding::warning('launcher images', 'The launcher has no image to show on its highlights page.', 'add one in /admin/launcherImages and turn it on');
    }

    private function shop(): OpeningFinding
    {
        return ShopItem::exists()
            ? OpeningFinding::ok('shop', ShopItem::count().' articles are in the shop. Check that they fit the pack: a program cannot tell.')
            : OpeningFinding::warning('shop', 'The shop has no article besides the cosmetics.', 'nothing to do if this is what you want');
    }

    private function scheduler(): OpeningFinding
    {
        $beat = (int) Cache::get(config('metrics.scheduler_heartbeat_key'), 0);

        return $beat >= time() - self::SCHEDULER_LATE_SECONDS
            ? OpeningFinding::ok('background tasks', 'The background tasks run.')
            : OpeningFinding::warning('background tasks', 'The background tasks do not run: old reports are never deleted and seasonal badges never end.', 'start the scheduler container (php artisan schedule:work)');
    }

    private function startedPlayers(): OpeningFinding
    {
        $players = DB::table('player_paths')->distinct()->pluck('user_id')
            ->merge(DB::table('progression_milestones')->join('users', 'users.active_progression_id', '=', 'progression_milestones.progression_id')->distinct()->pluck('users.id'))
            ->unique()->count();

        return $players === 0
            ? OpeningFinding::ok('players', 'Every player starts from zero.')
            : OpeningFinding::warning('players', "{$players} players already have progress. Normal once the beta is open, not on a new world.", 'before the opening only: php artisan players:reset shows what would go');
    }

    /** @param array<string, int> $versions what the database holds, by key */
    private function outdated(string $file, string $list, string $key, array $versions): int
    {
        return count(array_filter($this->catalogueFile($file, $list), fn (array $entry) => ($versions[$entry[$key]] ?? 0) < $entry['version']));
    }

    /** @return list<array<string, mixed>> */
    private function catalogueFile(string $file, string $list): array
    {
        return File::json(resource_path($file), JSON_THROW_ON_ERROR)[$list];
    }
}
