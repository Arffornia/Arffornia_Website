<?php

namespace App\Cosmetics;

use App\Models\Cosmetic;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;

/** What the wardrobe page shows: the cosmetics a player owns, by slot, and the one chosen in each slot. */
final class Closet
{
    public function __construct(private readonly Wardrobe $wardrobe) {}

    /**
     * `slots` has the player slots with something in them; `team` what the player owns for the team slots, which nobody wears.
     *
     * @return array{slots: list<array{slot: string, drawn: bool, chosen: string|null, items: list<array<string, mixed>>}>, empty: list<string>, team: list<array<string, mixed>>}
     */
    public function of(User $player): array
    {
        $loadout = $this->wardrobe->loadout($player);
        $owned = Cosmetic::whereIn('key', $this->wardrobe->owned($player)->pluck('cosmetic_key'))->orderBy('key')->get();

        $slots = [];
        $empty = [];
        foreach (Cosmetic::PLAYER_SLOTS as $slot) {
            $items = $this->items($owned->where('slot', $slot), $loadout[$slot] ?? null);
            if ($items === []) {
                $empty[] = $slot;

                continue;
            }
            $slots[] = [
                'slot' => $slot,
                'drawn' => $owned->firstWhere('slot', $slot)->isDrawnInGame(),
                'chosen' => collect($items)->firstWhere('chosen', true)['name'] ?? null,
                'items' => $items,
            ];
        }

        return ['slots' => $slots, 'empty' => $empty, 'team' => $this->items($owned->whereIn('slot', Cosmetic::TEAM_SLOTS), null)];
    }

    /**
     * @param  Collection<int, Cosmetic>  $cosmetics
     * @return list<array{key: string, id: string, slot: string, name: string, description: string, image: string|null, chosen: bool}>
     */
    private function items(Collection $cosmetics, ?string $chosen): array
    {
        $locale = App::getLocale() === 'fr' ? 'fr' : 'en';

        return $cosmetics->map(fn (Cosmetic $c) => [
            'key' => $c->key,
            'id' => $c->shortId(),
            'slot' => $c->slot,
            'name' => $c->name[$locale],
            'description' => $c->description[$locale],
            'image' => $c->pictureUrl(),
            'chosen' => $c->key === $chosen,
        ])->values()->all();
    }
}
