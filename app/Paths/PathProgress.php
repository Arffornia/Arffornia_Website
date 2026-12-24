<?php

namespace App\Paths;

use App\Cosmetics\Wardrobe;
use App\Economy\Wallet;
use App\Models\Cosmetic;
use App\Models\PathQuest;
use App\Models\PendingReward;
use App\Models\User;
use App\Rewards\RewardGrants;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Player paths (spec 027): pick and switch (24 h rolling cooldown, the first pick is free), XP through a keyed ledger
 * (`path_xp_events`, `player_paths.xp` is its cached sum), and level grants once per player, path and level, ever.
 * Every write locks the player's row first.
 */
class PathProgress
{
    public const SOURCE_QUEST = 'quest';

    public const SOURCE_TUTORIAL = 'tutorial';

    public const SOURCE_EVENT = 'event';

    public const SOURCE_ADMIN = 'admin';

    public const SOURCE_CONTRACT = 'contract';

    public function __construct(
        private readonly PathCatalogue $catalogue,
        private readonly Wallet $wallet,
        private readonly RewardGrants $grants,
        private readonly Wardrobe $wardrobe,
    ) {}

    /** @return array<string, mixed> */
    public function state(User $user): array
    {
        $user = User::findOrFail($user->id);
        $rows = DB::table('player_paths')->where('user_id', $user->id)->get()->keyBy('path');
        $nextSwitch = $this->nextSwitchAt($user);
        $maxLevel = $this->catalogue->maxLevel();

        return [
            'active_path' => $user->getAttribute('active_path'),
            'switched_at' => $this->switchedAt($user)?->toIso8601String(),
            'next_switch_at' => $nextSwitch?->isFuture() ? $nextSwitch->toIso8601String() : null,
            'banked_xp' => (int) $user->getAttribute('path_xp_banked'),
            'paths' => collect($this->catalogue->keys())->map(function (string $path) use ($rows, $maxLevel) {
                $row = $rows->get($path);
                $level = $row === null ? null : (int) $row->level;

                return [
                    'path' => $path,
                    'started' => $row !== null,
                    'xp' => $row === null ? 0 : (int) $row->xp,
                    'level' => $level,
                    'level_name' => $level === null ? null : $this->catalogue->level($path, $level)['name'],
                    'next_level_xp' => $level === null || $level >= $maxLevel ? null : (int) config('paths.levels')[$level + 1],
                ];
            })->values()->all(),
        ];
    }

    /** Picks or switches the active path. The first pick also gives the banked tour XP and level 1. */
    public function choose(User $user, string $path): void
    {
        if (! $this->catalogue->has($path)) {
            throw new PathRefused('unknown_path', 422);
        }

        DB::transaction(function () use ($user, $path) {
            $locked = $this->lock($user);
            $active = $locked->getAttribute('active_path');
            if ($active === $path) {
                return;
            }
            $nextSwitch = $this->nextSwitchAt($locked);
            if ($active !== null && $nextSwitch !== null && $nextSwitch->isFuture()) {
                throw new PathRefused('cooldown', 409, (int) ceil(now()->diffInSeconds($nextSwitch)));
            }

            $this->ensureRow($locked, $path);
            $locked->forceFill([
                'active_path' => $path,
                'path_switched_at' => $active === null ? $locked->getAttribute('path_switched_at') : now(),
            ])->save();

            $this->grantLevels($locked, $path, (int) DB::table('player_paths')->where('user_id', $locked->id)->where('path', $path)->value('level'));

            $banked = (int) $locked->getAttribute('path_xp_banked');
            if ($banked > 0) {
                $this->addXp($locked, $path, $banked, self::SOURCE_TUTORIAL, "tutorial:user:{$locked->id}", 'tutorial');
                $locked->forceFill(['path_xp_banked' => 0])->save();
            }
        });
    }

    /**
     * A quest of the active path, completed once per player. XP and Arffs come from the catalogue.
     *
     * @return array{replayed: bool, xp: int, arffs: int}
     */
    public function completeQuest(User $user, string $questKey): array
    {
        return DB::transaction(function () use ($user, $questKey) {
            $locked = $this->lock($user);
            $quest = PathQuest::where('key', $questKey)->first();
            if ($quest === null) {
                throw new PathRefused('unknown_quest', 404);
            }
            // A retry after the quest was retired still gets its first answer.
            $key = "quest:{$locked->id}:{$quest->key}";
            if (DB::table('path_xp_events')->where('idempotency_key', $key)->exists()) {
                return ['replayed' => true, 'xp' => $quest->xp, 'arffs' => $quest->arffs];
            }
            if ($quest->status !== PathQuest::STATUS_PUBLISHED) {
                throw new PathRefused('unknown_quest', 404);
            }
            if ($locked->getAttribute('active_path') !== $quest->path) {
                throw new PathRefused('not_active');
            }

            $this->addXp($locked, $quest->path, $quest->xp, self::SOURCE_QUEST, $key, $quest->key);
            // After an admin reset the ledger entry stays: a replay pays no Arffs, even if the catalogue amount changed.
            $arffs = $quest->arffs > 0 && $this->wallet->entryFor($key) === null ? $quest->arffs : 0;
            if ($arffs > 0) {
                $this->wallet->credit($locked, $arffs, Wallet::REASON_QUEST, $key, $quest->key);
            }

            return ['replayed' => false, 'xp' => $quest->xp, 'arffs' => $arffs];
        });
    }

    /**
     * End of the tour (spec 023 step 6), once per account: the tour kit, and 100 XP to the active path, or banked
     * until the first pick ("Later").
     */
    public function tutorialCompleted(User $user): PendingReward
    {
        return DB::transaction(function () use ($user) {
            $locked = $this->lock($user);
            $kit = $this->catalogue->kit('tutorial_end');
            $reward = $this->grants->queue($locked, $kit['contents'], PendingReward::SOURCE_TUTORIAL, "tutorial_end:user:{$locked->id}", $kit['label']);

            $key = "tutorial:user:{$locked->id}";
            $given = DB::table('path_xp_events')->where('idempotency_key', $key)->exists() || (int) $locked->getAttribute('path_xp_banked') > 0;
            if (! $given && (int) config('paths.tutorial_xp') > 0) {
                $xp = (int) config('paths.tutorial_xp');
                $active = $locked->getAttribute('active_path');
                if ($active !== null) {
                    $this->addXp($locked, $active, $xp, self::SOURCE_TUTORIAL, $key, 'tutorial');
                } else {
                    $locked->forceFill(['path_xp_banked' => $xp])->save();
                }
            }

            return $reward;
        });
    }

    /**
     * Admin or event XP on a path the player has started, logged with the admin and a reason; levels reached are
     * granted as usual. Returns false for a replay; a key reused for another grant is refused.
     */
    public function grantXp(User $user, string $path, int $amount, string $source, string $key, string $ref, ?int $actorId): bool
    {
        if (! $this->catalogue->has($path)) {
            throw new PathRefused('unknown_path', 422);
        }

        return DB::transaction(function () use ($user, $path, $amount, $source, $key, $ref, $actorId) {
            $locked = $this->lock($user);
            $existing = DB::table('path_xp_events')->where('idempotency_key', $key)->first();
            if ($existing !== null) {
                if ($existing->path !== $path || (int) $existing->delta !== $amount || (int) $existing->user_id !== $locked->id) {
                    throw new PathRefused('key_reused');
                }

                return false;
            }
            if (! DB::table('player_paths')->where('user_id', $locked->id)->where('path', $path)->exists()) {
                throw new PathRefused('not_started');
            }
            $this->addXp($locked, $path, $amount, $source, $key, $ref, $actorId);

            return true;
        });
    }

    /**
     * Admin reset (staging only): the player's paths go back to a first join. Arffs stay: the quest and kit ledger
     * keys are kept, so a replayed quest pays its XP again but not its Arffs. The level and tour kits are queued
     * again on replay, so their grant keys are freed and kits not yet delivered are dropped.
     */
    public function reset(User $user): void
    {
        DB::transaction(function () use ($user) {
            $locked = $this->lock($user);
            $kits = PendingReward::where('user_id', $locked->id)
                ->where(fn ($q) => $q->where('grant_key', 'like', "path_level:{$locked->id}:%")->orWhere('grant_key', "tutorial_end:user:{$locked->id}"));
            (clone $kits)->whereIn('status', [PendingReward::STATUS_PENDING, PendingReward::STATUS_ON_HOLD])->delete();
            $kits->update(['grant_key' => null]);

            DB::table('path_level_grants')->where('user_id', $locked->id)->delete();
            DB::table('path_xp_events')->where('user_id', $locked->id)->delete();
            DB::table('player_paths')->where('user_id', $locked->id)->delete();
            $locked->forceFill(['active_path' => null, 'path_switched_at' => null, 'path_xp_banked' => 0])->save();
        });
    }

    /**
     * Cosmetics of a level a player reached but never received. A revoked one keeps its row, so it is not listed.
     *
     * @return list<array{user_id: int, path: string, level: int, key: string}>
     */
    public function missingCosmetics(): array
    {
        $missing = [];
        foreach ($this->catalogue->paths() as $path => $definition) {
            foreach ($definition['levels'] as $level) {
                foreach ($level['cosmetics'] as $key) {
                    $users = DB::table('path_level_grants')->where('path', $path)->where('level', $level['level'])
                        ->whereNotExists(fn ($q) => $q->from('cosmetic_entitlements')
                            ->whereColumn('cosmetic_entitlements.user_id', 'path_level_grants.user_id')->where('cosmetic_key', $key))
                        ->orderBy('user_id')->pluck('user_id');
                    foreach ($users as $userId) {
                        $missing[] = ['user_id' => (int) $userId, 'path' => $path, 'level' => $level['level'], 'key' => $key];
                    }
                }
            }
        }

        return $missing;
    }

    /** Gives {@see missingCosmetics} that the site knows now; returns how many. */
    public function restoreCosmetics(): int
    {
        $missing = $this->missingCosmetics();
        $unknown = Cosmetic::notGivable(array_values(array_unique(array_column($missing, 'key'))));
        $given = 0;
        foreach ($missing as $entry) {
            if (in_array($entry['key'], $unknown, true)) {
                continue;
            }
            $this->wardrobe->grant(User::findOrFail($entry['user_id']), $entry['key'], PendingReward::SOURCE_PATH_LEVEL, "path_level:{$entry['path']}:{$entry['level']}");
            $given++;
        }

        return $given;
    }

    public function nextSwitchAt(User $user): ?Carbon
    {
        return $this->switchedAt($user)?->copy()->addHours((int) config('paths.switch_cooldown_hours'));
    }

    private function switchedAt(User $user): ?Carbon
    {
        $at = $user->getAttribute('path_switched_at');

        return $at === null ? null : Carbon::parse($at);
    }

    private function lock(User $user): User
    {
        return User::whereKey($user->id)->lockForUpdate()->firstOrFail();
    }

    private function ensureRow(User $user, string $path): void
    {
        DB::table('player_paths')->insertOrIgnore([
            'user_id' => $user->id, 'path' => $path, 'xp' => 0, 'level' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function addXp(User $user, string $path, int $delta, string $source, string $key, string $ref, ?int $actorId = null): void
    {
        DB::table('path_xp_events')->insert([
            'user_id' => $user->id, 'path' => $path, 'delta' => $delta, 'source' => $source, 'ref' => $ref,
            'idempotency_key' => $key, 'actor_id' => $actorId, 'created_at' => now(),
        ]);

        $row = DB::table('player_paths')->where('user_id', $user->id)->where('path', $path)->first();
        $xp = (int) $row->xp + $delta;
        $level = max((int) $row->level, $this->catalogue->levelFor($xp));
        DB::table('player_paths')->where('id', $row->id)->update(['xp' => $xp, 'level' => $level, 'updated_at' => now()]);

        $this->grantLevels($user, $path, $level);
    }

    /** Levels 1 to `upTo` of a path, each once per player ever: a kit, its cosmetics and an announced label. */
    private function grantLevels(User $user, string $path, int $upTo): void
    {
        $granted = DB::table('path_level_grants')->where('user_id', $user->id)->where('path', $path)->pluck('level')->map(fn ($l) => (int) $l)->all();

        for ($level = 1; $level <= $upTo; $level++) {
            if (in_array($level, $granted, true)) {
                continue;
            }
            $kit = $this->catalogue->kit($this->catalogue->level($path, $level)['kit']);
            $reward = $this->grants->queue(
                $user,
                $this->givableContents($user, $path, $level),
                PendingReward::SOURCE_PATH_LEVEL,
                "path_level:{$user->id}:{$path}:{$level}",
                $kit['label'],
            );
            DB::table('path_level_grants')->insert([
                'user_id' => $user->id, 'path' => $path, 'level' => $level, 'pending_reward_id' => $reward->id, 'created_at' => now(),
            ]);
        }
    }

    /**
     * What a level gives, without the cosmetics the site does not know: a player keeps their path and kit even when the
     * cosmetics catalogue is not loaded. {@see restoreCosmetics} gives the missing ones later.
     *
     * @return list<array<string, mixed>>
     */
    private function givableContents(User $user, string $path, int $level): array
    {
        $contents = $this->catalogue->levelContents($path, $level);
        $unknown = Cosmetic::notGivable($this->catalogue->level($path, $level)['cosmetics']);
        if ($unknown === []) {
            return $contents;
        }
        Log::error('Path level given without its unknown cosmetics; run php artisan opening:check --seed', [
            'user_id' => $user->id, 'path' => $path, 'level' => $level, 'cosmetics' => $unknown,
        ]);

        return array_values(array_filter($contents, fn (array $entry) => $entry['type'] !== 'cosmetic' || ! in_array($entry['key'], $unknown, true)));
    }
}
