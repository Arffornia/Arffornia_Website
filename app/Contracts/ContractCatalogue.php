<?php

namespace App\Contracts;

use App\Rewards\RewardCatalog;

/**
 * What a contract can ask for (`resources/contracts/catalogue.json`), in the order the weeks take them. Each entry is
 * counted by the mod with the quest grammar; `content:check` reads this file too.
 */
class ContractCatalogue
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $entries = null;

    /** @return array<string, array<string, mixed>> key => entry */
    public function entries(): array
    {
        return $this->entries ??= collect(json_decode((string) file_get_contents(resource_path('contracts/catalogue.json')), true, flags: JSON_THROW_ON_ERROR)['contracts'])
            ->keyBy('key')->all();
    }

    /** The entry after the last one used that $stage allows, back to the first at the end of the list. */
    public function after(?string $lastKey, int $stage): string
    {
        $keys = array_keys($this->entries());
        $index = $lastKey === null ? false : array_search($lastKey, $keys, true);
        $start = $index === false ? 0 : $index + 1;
        foreach ([...array_slice($keys, $start), ...array_slice($keys, 0, $start)] as $key) {
            if (self::stage($this->entries()[$key]['criteria']) <= $stage) {
                return $key;
            }
        }

        return $keys[0];
    }

    /**
     * The stage a player needs for the criteria to count.
     *
     * @param  array<string, mixed>  $criteria
     */
    public static function stage(array $criteria): int
    {
        return max([1, ...array_column($criteria['conditions'] ?? [], 'n')]);
    }

    /**
     * The columns of a contract row for a catalogue entry, with today's reward amounts.
     *
     * @return array<string, mixed>
     */
    public function columns(string $key): array
    {
        $entry = $this->entries()[$key];

        return [
            'key' => $entry['key'],
            'criteria' => $entry['criteria'],
            'target' => $entry['target'],
            'icon' => $entry['icon'],
            'task' => $entry['task'],
            'name' => $entry['name'],
            'brief' => $entry['brief'],
            'reward' => RewardCatalog::validate([
                ['type' => 'currency', 'amount' => (int) config('contracts.reward.arffs')],
                ['type' => 'item', 'item' => $entry['decor'], 'count' => (int) config('contracts.reward.decor_count')],
            ]),
            'path_xp' => (int) config('contracts.reward.path_xp'),
        ];
    }
}
