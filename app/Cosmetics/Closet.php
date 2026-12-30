<?php

namespace App\Cosmetics;

use App\Models\Cosmetic;
use App\Models\CosmeticEntitlement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What the wardrobe page shows: the cosmetics a player owns, by slot, and the one chosen in each slot. */
final class Closet
{
    public function __construct(private readonly Wardrobe $wardrobe) {}

    /**
     * `slots` has the player slots with something in them, `drawn` when the game shows at least one of its items; `team` what the player owns for the team slots, which nobody wears.
     *
     * @return array{slots: list<array{slot: string, drawn: bool, chosen: string|null, items: list<array<string, mixed>>}>, team: list<array<string, mixed>>}
     */
    public function of(User $player): array
    {
        $loadout = $this->wardrobe->loadout($player);
        $entitlements = $this->wardrobe->owned($player);
        $refundableUntil = $entitlements->mapWithKeys(fn (CosmeticEntitlement $e) => [$e->cosmetic_key => $this->wardrobe->undoableUntil($e)])->filter()->all();
        $owned = Cosmetic::whereIn('key', $entitlements->pluck('cosmetic_key'))->orderBy('key')->get();

        $slots = [];
        foreach (Cosmetic::PLAYER_SLOTS as $slot) {
            $items = $this->items($owned->where('slot', $slot), $loadout[$slot] ?? null, $refundableUntil);
            if ($items === []) {
                continue;
            }
            $slots[] = [
                'slot' => $slot,
                'drawn' => in_array(true, array_column($items, 'drawn'), true),
                'chosen' => collect($items)->firstWhere('chosen', true)['name'] ?? null,
                'items' => $items,
            ];
        }

        return ['slots' => $slots, 'team' => $this->items($owned->whereIn('slot', Cosmetic::TEAM_SLOTS), null, $refundableUntil)];
    }

    /**
     * @param  Collection<int, Cosmetic>  $cosmetics
     * @param  array<string, Carbon>  $refundableUntil  by key, the purchases that can still be undone
     * @return list<array{key: string, id: string, slot: string, name: string, description: string, image: string|null, chosen: bool, drawn: bool, refundable_until: Carbon|null}>
     */
    private function items(Collection $cosmetics, ?string $chosen, array $refundableUntil): array
    {
        return $cosmetics->map(fn (Cosmetic $c) => [
            'key' => $c->key,
            'id' => $c->shortId(),
            'slot' => $c->slot,
            'name' => $c->localizedName(),
            'description' => $c->localizedDescription(),
            'image' => $c->pictureUrl(),
            'chosen' => $c->key === $chosen,
            'drawn' => $c->isDrawnInGame(),
            'refundable_until' => $refundableUntil[$c->key] ?? null,
        ])->values()->all();
    }
}
