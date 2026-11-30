<?php

namespace App\Achievements;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Rarity (spec 024): the share of eligible players (an hour of play in the last 90 days) who hold each level,
 * computed nightly into achievement_stats. Under the minimum of eligible players the share is not shown (D9).
 */
class RarityService
{
    public const BANDS = ['common' => 0.5, 'uncommon' => 0.2, 'rare' => 0.05, 'epic' => 0.01, 'legendary' => 0.0];

    /** @var array<string, array{share: float, holders: int, eligible: int}>|null */
    private ?array $stats = null;

    private ?bool $shows = null;

    public static function band(float $share): string
    {
        foreach (self::BANDS as $band => $min) {
            if ($share >= $min) {
                return $band;
            }
        }

        return 'legendary';
    }

    /** @return list<int> user ids */
    public function eligibleUsers(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        return DB::table('player_playtime')
            ->where('day', '>=', $now->subDays((int) config('achievements.eligible_days'))->toDateString())
            ->groupBy('user_id')
            ->havingRaw('SUM(seconds) >= ?', [(int) config('achievements.eligible_seconds')])
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    public function compute(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $eligible = $this->eligibleUsers($now);
        $total = count($eligible);
        $holders = DB::table('user_achievements')->whereNull('revoked_at')->whereIn('user_id', $eligible)
            ->groupBy('achievement_id', 'level')->selectRaw('achievement_id, level, COUNT(*) as holders')->get();
        $levels = DB::table('user_achievements')->select('achievement_id', 'level')->distinct()->get();

        DB::transaction(function () use ($levels, $holders, $total, $now) {
            DB::table('achievement_stats')->delete();
            $byKey = $holders->keyBy(fn ($row) => $row->achievement_id . '#' . $row->level);
            foreach ($levels as $level) {
                $count = (int) ($byKey[$level->achievement_id . '#' . $level->level]->holders ?? 0);
                DB::table('achievement_stats')->insert([
                    'achievement_id' => $level->achievement_id, 'level' => $level->level, 'holders' => $count,
                    'eligible' => $total, 'share' => $total === 0 ? 0 : $count / $total, 'computed_at' => $now,
                ]);
            }
        });
        $this->stats = null;
        $this->shows = null;

        return $levels->count();
    }

    /** Whether there are enough eligible players for shares to mean something. */
    public function showsRarity(): bool
    {
        return $this->shows ??= (int) DB::table('achievement_stats')->max('eligible') >= (int) config('achievements.rarity_min_eligible');
    }

    /** The share of a level in 0..1, or null when it is not shown (too few players, or never computed). */
    public function share(string $achievementId, int $level): ?float
    {
        if (! $this->showsRarity()) {
            return null;
        }
        $this->stats ??= DB::table('achievement_stats')->get()
            ->mapWithKeys(fn ($row) => [$row->achievement_id . '#' . $row->level => (float) $row->share])->all();

        return $this->stats[$achievementId . '#' . $level] ?? 0.0;
    }
}
