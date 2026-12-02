<?php

namespace App\Http\Controllers;

use App\Models\TutorialEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Funnel events of the game server's outbox (spec 023 Telemetry). The mod drops what is accepted. */
class TutorialEventController extends Controller
{
    private const ID = 'regex:/^[a-z0-9_.-]+:[a-z0-9_.\/-]+$/';

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'events' => ['required', 'array', 'list', 'max:200'],
            'events.*.id' => ['required', 'uuid'],
            'events.*.player_uuid' => ['required', 'string', 'regex:/^[0-9a-f]{32}$/'],
            'events.*.event' => ['required', Rule::in(TutorialEvent::EVENTS)],
            'events.*.occurred_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String()],
            'events.*.tutorial' => ['nullable', 'string', 'max:96', self::ID],
            'events.*.version' => ['nullable', 'integer', 'min:0'],
            'events.*.step' => ['nullable', 'string', 'max:64'],
            'events.*.step_index' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'events.*.seconds' => ['nullable', 'integer', 'min:0'],
            'events.*.outcome' => ['nullable', Rule::in(['done', 'skipped', 'on', 'off'])],
            'events.*.entry' => ['nullable', Rule::in(TutorialEvent::ENTRIES)],
            'events.*.party_size' => ['nullable', 'integer', 'min:1', 'max:16'],
            'events.*.reason' => ['nullable', Rule::in(TutorialEvent::REASONS)],
            'events.*.category' => ['nullable', 'string', 'max:32'],
            'events.*.detail' => ['nullable', 'string', 'max:64'],
        ]);

        $columns = ['tutorial', 'version', 'step', 'step_index', 'seconds', 'outcome', 'entry', 'party_size', 'reason', 'category', 'detail'];
        $rows = array_map(fn (array $event) => [
            'event_id' => $event['id'],
            'player_uuid' => $event['player_uuid'],
            'event' => $event['event'],
            'occurred_at' => Carbon::parse($event['occurred_at']),
            'created_at' => now(),
            ...array_fill_keys($columns, null),
            ...array_intersect_key($event, array_flip($columns)),
        ], $validated['events']);
        TutorialEvent::insertOrIgnore($rows);

        return response()->json(['accepted' => array_column($validated['events'], 'id')]);
    }
}
