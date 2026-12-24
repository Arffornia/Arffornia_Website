<?php

namespace App\Http\Controllers;

use App\Content\PackVisibility;
use App\Cosmetics\CosmeticRefused;
use App\Cosmetics\Wardrobe;
use App\Economy\PlayerAccess;
use App\Economy\Wallet;
use App\Models\Cosmetic;
use App\Models\CosmeticEntitlement;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Cosmetics catalogue, ownership, loadout and Arff purchases (spec 027 Endpoints). */
class CosmeticController extends Controller
{
    public const KEY_PATTERN = 'arffornia:[a-z_]+/[a-z0-9_]{1,64}';

    public function __construct(private readonly Wardrobe $wardrobe, private readonly Wallet $wallet, private readonly PackVisibility $visibility) {}

    /**
     * Public: every published cosmetic with its price and how to earn it, before sign-in (Usage Guidelines). One that
     * cannot be had for now is listed only when a player already owns it.
     */
    public function catalogue(): JsonResponse
    {
        $owned = CosmeticEntitlement::whereNull('revoked_at')->distinct()->pluck('cosmetic_key')->all();

        return response()->json([
            'cosmetics' => Cosmetic::published()->orderBy('slot')->orderBy('key')->get()
                ->filter(fn (Cosmetic $c) => $this->visibility->showsCosmetic($c) || in_array($c->key, $owned, true))
                ->map(fn (Cosmetic $c) => [
                    'key' => $c->key,
                    'slot' => $c->slot,
                    'name' => $c->name,
                    'description' => $c->description,
                    'earn' => $c->earn,
                    'rarity' => $c->rarity,
                    'price' => $c->price,
                    'for_sale' => $c->isForSale(),
                    'species' => $c->species,
                    'supporter_style' => $c->supporter_style,
                    'event_only' => $c->event_only,
                    'available_from' => $c->available_from?->toIso8601String(),
                    'available_until' => $c->available_until?->toIso8601String(),
                    'asset_version' => $c->asset_version,
                ])->values(),
        ]);
    }

    public function player(Request $request, string $playerUuid): JsonResponse
    {
        $player = User::where('uuid', $playerUuid)->first();
        if ($player === null) {
            return response()->json(['message' => __('api.player.not_found')], Response::HTTP_NOT_FOUND);
        }
        if (! PlayerAccess::canRead($request->user(), $player)) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }

        return response()->json($this->state($player));
    }

    /** Game server or owner (website, launcher); refuses what the player does not own. */
    public function equip(Request $request, string $playerUuid): JsonResponse
    {
        $data = $request->validate([
            'slot' => ['required', 'string', 'max:24'],
            'key' => ['present', 'nullable', 'string', 'max:128'],
        ]);
        $player = User::where('uuid', $playerUuid)->first();
        if ($player === null) {
            return response()->json(['message' => __('api.player.not_found')], Response::HTTP_NOT_FOUND);
        }
        $caller = $request->user();
        if (! PlayerAccess::isGameServer($caller) && ! PlayerAccess::isOwner($caller, $player)) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }

        try {
            $equipped = $this->wardrobe->equip($player, $data['slot'], $data['key']);
        } catch (CosmeticRefused $e) {
            return $this->refused($e);
        }

        return response()->json(['equipped' => (object) $equipped]);
    }

    public function buy(Request $request, string $key): JsonResponse
    {
        $buyer = $request->user();
        if (! $buyer instanceof User) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }

        try {
            $this->wardrobe->buy($buyer, $key);
        } catch (CosmeticRefused $e) {
            return $this->refused($e);
        }

        return response()->json(['key' => $key, 'balance' => $this->wallet->balance($buyer)], Response::HTTP_CREATED);
    }

    public function undo(Request $request, string $key): JsonResponse
    {
        $buyer = $request->user();
        if (! $buyer instanceof User) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }

        try {
            $balance = $this->wardrobe->undo($buyer, $key);
        } catch (CosmeticRefused $e) {
            return $this->refused($e);
        }

        return response()->json(['key' => $key, 'balance' => $balance]);
    }

    /** @return array{owned: list<array<string, mixed>>, equipped: object} */
    private function state(User $player): array
    {
        return [
            'owned' => $this->wardrobe->owned($player)->map(fn (CosmeticEntitlement $e) => [
                'key' => $e->cosmetic_key,
                'source' => $e->source,
                'granted_at' => $e->granted_at->toIso8601String(),
            ])->values()->all(),
            'equipped' => (object) $this->wardrobe->loadout($player),
        ];
    }

    private function refused(CosmeticRefused $e): JsonResponse
    {
        $message = match ($e->reason) {
            'not_for_sale' => __('api.cosmetic.not_for_sale'),
            'already_owned' => __('api.cosmetic.already_owned'),
            'insufficient' => __('api.cosmetic.insufficient'),
            'shop_locked' => __('api.cosmetic.shop_locked'),
            'not_undoable' => __('api.cosmetic.not_undoable'),
            'not_owned' => __('api.cosmetic.not_owned'),
            'wrong_slot' => __('api.cosmetic.wrong_slot'),
            default => __('api.cosmetic.unknown_slot'),
        };

        return response()->json(['message' => $message, 'code' => $e->reason], $e->status);
    }
}
