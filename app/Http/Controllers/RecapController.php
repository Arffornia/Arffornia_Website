<?php

namespace App\Http\Controllers;

use App\Economy\PlayerAccess;
use App\Models\User;
use App\Recap\Recap;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** What happened since a player's last visit (docs/api/recap.md). */
class RecapController extends Controller
{
    public function __construct(private readonly Recap $recap) {}

    public function show(Request $request, string $playerUuid): JsonResponse
    {
        $player = User::where('uuid', $playerUuid)->first();
        if ($player === null) {
            return response()->json(['message' => __('api.player.not_found')], Response::HTTP_NOT_FOUND);
        }
        if (! PlayerAccess::canRead($request->user(), $player)) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }
        $validated = $request->validate(['since' => ['sometimes', 'integer', 'min:1577836800000', 'max:4102444800000']]);

        $since = match (true) {
            isset($validated['since']) => CarbonImmutable::createFromTimestampMs((int) $validated['since']),
            $player->last_connexion !== null => CarbonImmutable::parse($player->last_connexion),
            default => null,
        };

        return response()->json($this->recap->for($player, $since));
    }
}
