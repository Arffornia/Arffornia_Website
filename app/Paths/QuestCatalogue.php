<?php

namespace App\Paths;

use App\Content\PackVisibility;
use App\Models\PathQuest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Loads `resources/paths/quests.json`. New quests are created; an existing one changes only on a higher `version`.
 * The catalogue version the mod polls is a hash of the pack, of what it hides and of the published keys and versions.
 */
class QuestCatalogue
{
    public function __construct(private readonly PathCatalogue $paths, private readonly PackVisibility $visibility) {}

    /** @return array{created: int, updated: int, unchanged: int} */
    public function seed(string $file): array
    {
        $document = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        // Validated for shape, then read whole: the criteria carry trigger-specific fields the rules do not list.
        Validator::make(['quests' => $document['quests'] ?? null], [
            'quests' => ['required', 'array', 'list'],
            'quests.*.key' => ['required', 'string', 'max:128', 'regex:/^arffornia:[a-z]+\/[a-z0-9_]+$/', 'distinct'],
            'quests.*.path' => ['required', Rule::in($this->paths->keys())],
            'quests.*.band' => ['required', Rule::in(['early', 'mid', 'late'])],
            'quests.*.name.en' => ['required', 'string', 'max:80'],
            'quests.*.name.fr' => ['required', 'string', 'max:80'],
            'quests.*.description.en' => ['required', 'string', 'max:200'],
            'quests.*.description.fr' => ['required', 'string', 'max:200'],
            'quests.*.xp' => ['required', 'integer', 'min:'.(int) config('paths.quest_xp.min'), 'max:'.(int) config('paths.quest_xp.max')],
            'quests.*.arffs' => ['required', 'integer', 'min:'.(int) config('paths.quest_arffs.min'), 'max:'.(int) config('paths.quest_arffs.max')],
            'quests.*.criteria' => ['required', 'array'],
            'quests.*.criteria.trigger' => ['required', 'string', 'regex:/^[a-z_]+$/'],
            'quests.*.waits_for' => ['sometimes', 'array'],
            'quests.*.waits_for.*' => ['nullable', 'string', 'max:128'],
            'quests.*.target' => ['required', 'integer', 'min:1'],
            'quests.*.version' => ['required', 'integer', 'min:1'],
            'quests.*.status' => ['required', Rule::in(['draft', 'published', 'retired'])],
        ])->validate();
        $quests = $document['quests'];

        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0];
        DB::transaction(function () use ($quests, &$counts) {
            foreach ($quests as $quest) {
                $existing = PathQuest::where('key', $quest['key'])->first();
                if ($existing !== null && $existing->version >= $quest['version']) {
                    $counts['unchanged']++;

                    continue;
                }
                ($existing ?? new PathQuest(['key' => $quest['key']]))->fill([
                    'path' => $quest['path'],
                    'band' => $quest['band'],
                    'xp' => $quest['xp'],
                    'arffs' => $quest['arffs'],
                    'document' => ['name' => $quest['name'], 'description' => $quest['description'], 'criteria' => $quest['criteria'], 'target' => $quest['target']]
                        + (isset($quest['waits_for']) ? ['waits_for' => $quest['waits_for']] : []),
                    'version' => $quest['version'],
                    'status' => $quest['status'],
                ])->save();
                $counts[$existing === null ? 'created' : 'updated']++;
            }
        });

        return $counts;
    }

    public function version(): string
    {
        $published = PathQuest::where('status', PathQuest::STATUS_PUBLISHED)->orderBy('key')->get(['key', 'version']);

        return substr(sha1($published->map(fn (PathQuest $q) => "{$q->key}@{$q->version}")->prepend(config('site.pack').'#'.$this->visibility->fingerprint())->implode(',')), 0, 16);
    }
}
