<?php

namespace App\Paths;

use App\Models\PathQuest;
use App\Models\User;
use App\Support\LocalizedText;
use Illuminate\Support\Facades\DB;

/**
 * A player's active path for their profile: level, points and the quests they can do now. The game keeps the count
 * inside a quest to itself, so a quest here is open or done, never half done.
 */
class PathOverview
{
    private const SHOWN = 3;

    private const FULL_PACK = 'launcher';

    private const BANDS = ['early' => 0, 'mid' => 1, 'late' => 2];

    public function __construct(
        private readonly PathCatalogue $catalogue,
        private readonly PathProgress $progress,
    ) {}

    /**
     * @param  array<string, mixed>|null  $state  the progression state, null when the viewer may not see it
     * @return array{name: string, level: int, max_level: int, title: string, xp: int, next_level_xp: ?int, quests: ?list<array{key: string, name: string, description: string, xp: int, arffs: int}>, open: int}|null null without an active path
     */
    public function of(User $user, ?array $state): ?array
    {
        $paths = $this->progress->state($user);
        $active = collect($paths['paths'])->firstWhere('path', $paths['active_path']);
        if ($active === null || $active['level'] === null) {
            return null;
        }
        $quests = $state === null ? null : $this->openQuests($user, $active['path'], $state);

        return [
            'name' => self::text($this->catalogue->paths()[$active['path']]['name']),
            'level' => $active['level'],
            'max_level' => $this->catalogue->maxLevel(),
            'title' => self::text($active['level_name']),
            'xp' => $active['xp'],
            'next_level_xp' => $active['next_level_xp'],
            'quests' => $quests === null ? null : array_map(fn (PathQuest $quest) => [
                'key' => $quest->key,
                'name' => self::text($quest->document['name']),
                'description' => self::text($quest->document['description']),
                'xp' => $quest->xp,
                'arffs' => $quest->arffs,
            ], array_slice($quests, 0, self::SHOWN)),
            'open' => $quests === null ? 0 : count($quests),
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<PathQuest> easiest first
     */
    private function openQuests(User $user, string $path, array $state): array
    {
        $done = DB::table('path_xp_events')->where('user_id', $user->id)->where('source', PathProgress::SOURCE_QUEST)->pluck('ref')->all();
        $milestones = array_column($state['completed'], 'key');

        return PathQuest::where('path', $path)->where('status', PathQuest::STATUS_PUBLISHED)->whereNotIn('key', $done)->orderBy('id')->get()
            ->filter(fn (PathQuest $quest) => $this->isInPack($quest) && $this->conditionsMet($quest, (int) $state['open_stage'], $milestones))
            ->sortBy(fn (PathQuest $quest) => self::BANDS[$quest->band] ?? count(self::BANDS))
            ->values()->all();
    }

    private function isInPack(PathQuest $quest): bool
    {
        if (config('site.pack') === self::FULL_PACK) {
            return true;
        }
        foreach (['item', 'block', 'entity', 'advancement'] as $field) {
            $id = $quest->document['criteria'][$field] ?? null;
            if (is_string($id) && ! in_array(explode(':', $id, 2)[0], $this->catalogue->coreMods(), true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The conditions the website can check; the game alone knows where a player stands.
     *
     * @param  list<string>  $milestones
     */
    private function conditionsMet(PathQuest $quest, int $openStage, array $milestones): bool
    {
        foreach ($quest->forPack()['criteria']['conditions'] ?? [] as $condition) {
            $isMet = match ($condition['type']) {
                'stage_at_least' => $openStage >= $condition['n'],
                'team_has' => in_array($condition['milestone'], $milestones, true),
                default => true,
            };
            if (! $isMet) {
                return false;
            }
        }

        return true;
    }

    /** @param array{en: string, fr: string} $text */
    private static function text(array $text): string
    {
        return (string) LocalizedText::pick($text['en'], $text['fr'], app()->getLocale());
    }
}
