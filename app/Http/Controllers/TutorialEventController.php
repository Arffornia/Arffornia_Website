<?php

namespace App\Http\Controllers;

use App\Models\TutorialEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Funnel events of the game server's outbox (spec 023 Telemetry). The mod drops what is accepted. */
class TutorialEventController extends Controller
{
    private const ID = 'regex:/^[a-z0-9_.-]+:[a-z0-9_.\/-]+$/';

    public function store(Request $request): JsonResponse
    {
        // Without its id an event cannot be acknowledged, so the whole batch is refused.
        $request->validate([
            'events' => ['required', 'array', 'list', 'max:200'],
            'events.*' => ['array'],
            'events.*.id' => ['required', 'uuid'],
        ]);

        $rules = [
            'id' => ['required', 'uuid'],
            'player_uuid' => ['required', 'string', 'regex:/^[0-9a-f]{32}$/'],
            'event' => ['required', Rule::in(TutorialEvent::EVENTS)],
            'occurred_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String()],
            'tutorial' => ['nullable', 'string', 'max:96', self::ID],
            'version' => ['nullable', 'integer', 'min:0'],
            'step' => ['nullable', 'string', 'max:64'],
            'step_index' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'seconds' => ['nullable', 'integer', 'min:0'],
            'outcome' => ['nullable', Rule::in(['done', 'skipped', 'on', 'off'])],
            'entry' => ['nullable', Rule::in(TutorialEvent::ENTRIES)],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:16'],
            'reason' => ['nullable', Rule::in(TutorialEvent::REASONS)],
            'category' => ['nullable', 'string', 'max:32'],
            'detail' => ['nullable', 'string', 'max:64'],
        ];
        $valid = [];
        $refused = [];
        foreach ($request->input('events') as $event) {
            $validator = Validator::make($event, $rules);
            if ($validator->passes()) {
                $valid[] = $validator->validated();
            } else {
                $refused[] = $event['id'];
                Log::warning('Tutorial event refused', ['fields' => $validator->errors()->keys()]);
            }
        }

        $columns = ['tutorial', 'version', 'step', 'step_index', 'seconds', 'outcome', 'entry', 'party_size', 'reason', 'category', 'detail'];
        $rows = array_map(fn (array $event) => [
            'event_id' => $event['id'],
            'player_uuid' => $event['player_uuid'],
            'event' => $event['event'],
            'occurred_at' => Carbon::parse($event['occurred_at']),
            'created_at' => now(),
            ...array_fill_keys($columns, null),
            ...array_intersect_key($event, array_flip($columns)),
        ], $valid);
        TutorialEvent::insertOrIgnore($rows);

        // A refused event would be refused forever, so the mod must drop it as well.
        return response()->json(['accepted' => array_column($request->input('events'), 'id'), 'refused' => $refused]);
    }
}
