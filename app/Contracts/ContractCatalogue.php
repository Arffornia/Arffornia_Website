<?php

namespace App\Contracts;

use App\Rewards\RewardCatalog;

/** The goods a contract can ask for (`resources/contracts/catalogue.json`), in the order the weeks take them. */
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

    /** @return array<string, mixed>|null */
    public function find(string $key): ?array
    {
        return $this->entries()[$key] ?? null;
    }

    /** The entry after the last one used, back to the first at the end of the list. */
    public function after(?string $lastKey): string
    {
        $keys = array_keys($this->entries());
        $index = $lastKey === null ? false : array_search($lastKey, $keys, true);

        return $index === false ? $keys[0] : $keys[($index + 1) % count($keys)];
    }

    /**
     * The columns of a contract row for a catalogue entry, with today's reward amounts.
     *
     * @return array<string, mixed>
     */
    public function columns(string $key): array
    {
        return $this->columnsOf($this->entries()[$key]);
    }

    /**
     * @param  array<string, mixed>  $entry  in the catalogue file's format
     * @return array<string, mixed>
     */
    public function columnsOf(array $entry): array
    {
        return [
            'key' => $entry['key'],
            'item' => $entry['item'],
            'crate_size' => $entry['crate_size'],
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
