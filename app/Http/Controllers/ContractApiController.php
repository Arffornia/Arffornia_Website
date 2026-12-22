<?php

namespace App\Http\Controllers;

use App\Contracts\ContractBoard;
use App\Contracts\DeliveryDesk;
use App\Economy\PlayerAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Orbital contract API of the game server (docs/api/contracts.md). */
class ContractApiController extends Controller
{
    public function __construct(private readonly ContractBoard $board, private readonly DeliveryDesk $desk) {}

    public function current(): JsonResponse
    {
        return response()->json($this->board->current());
    }

    public function deliveries(Request $request): JsonResponse
    {
        if (! PlayerAccess::isGameServer($request->user())) {
            return response()->json(['message' => __('api.forbidden')], Response::HTTP_FORBIDDEN);
        }
        $validated = $request->validate([
            'deliveries' => ['required', 'array', 'list', 'max:100'],
            'deliveries.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'deliveries.*.contract_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'deliveries.*.player_uuid' => ['required', 'string', 'regex:/^[0-9a-f]{32}$/'],
            'deliveries.*.crates' => ['required', 'integer', 'min:1', 'max:'.(int) config('contracts.max_crates_per_delivery')],
            'deliveries.*.occurred_at' => ['required', 'integer', 'min:1577836800000', 'max:4102444800000'],
        ]);

        $results = $this->desk->receive(array_map(fn (array $delivery) => [
            'id' => strtolower($delivery['id']),
            'contract_id' => (int) $delivery['contract_id'],
            'player_uuid' => $delivery['player_uuid'],
            'crates' => (int) $delivery['crates'],
            'occurred_at' => (int) $delivery['occurred_at'],
        ], $validated['deliveries']));

        return response()->json(['results' => $results] + $this->board->current());
    }
}
