<?php

namespace App\Progression;

use App\Models\Progression;
use App\Models\Stage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Copies a progression when a team takes the original, and brings the two together again without losing or counting
 * anything twice. A copy keeps the delivery events of its original as `module_carried`: the events both sides know are
 * what they had in common, the others are what was really delivered on one side only.
 */
class ProgressionUnion
{
    private const INSERT_ROWS = 200;

    private const DELIVERY_TYPES = [ProgressionStateService::EVENT_MODULE, ProgressionStateService::EVENT_CARRIED];

    public function __construct(private readonly SnapshotStore $snapshots) {}

    /** Nobody is named on the copied goals and deliveries, so rankings count each thing once. */
    public function copyOf(Progression $progression): Progression
    {
        $copy = $progression->replicate();
        $copy->copied_from_id = $progression->id;
        $copy->save();

        DB::table('progression_milestones')->insertUsing(
            ['progression_id', 'milestone_key', 'completed_at'],
            DB::table('progression_milestones')->where('progression_id', $progression->id)
                ->selectRaw('?, milestone_key, completed_at', [$copy->id]),
        );
        DB::table('progression_deliveries')->insertUsing(
            ['progression_id', 'stage_number', 'item', 'count'],
            DB::table('progression_deliveries')->where('progression_id', $progression->id)
                ->selectRaw('?, stage_number, item, count', [$copy->id]),
        );
        $this->insertEvents($copy->id, $this->carried($this->events($progression->id)));

        return $copy;
    }

    /** `$unused` keeps its rows, so a mistake can be repaired by hand, but its id now leads to `$kept`. */
    public function absorb(Progression $kept, Progression $unused): void
    {
        $this->unite($kept, $unused, true);

        Progression::where('merged_into_id', $unused->id)->update(['merged_into_id' => $kept->id]);
        Progression::where('copied_from_id', $unused->id)->whereKeyNot($kept->id)->update(['copied_from_id' => $kept->id]);
        Progression::whereKey($kept->id)->where('copied_from_id', $unused->id)->update(['copied_from_id' => null]);
        Progression::whereKey($unused->id)->update(['merged_into_id' => $kept->id]);
    }

    /** What a late call shows was in the original goes into every copy made since, as if the copies were made after it. */
    public function carryIntoCopiesOf(Progression $copied, Progression $source): void
    {
        foreach (Progression::where('copied_from_id', $copied->id)->whereKeyNot($source->id)->whereNull('merged_into_id')->orderBy('id')->get() as $copy) {
            $this->unite($copy, $source, false);
            $this->carryIntoCopiesOf($copy, $source);
        }
    }

    /** @param  bool  $credited  whether the players named on `$from` stay named on what `$into` receives */
    private function unite(Progression $into, Progression $from, bool $credited): void
    {
        $locked = Progression::whereKey([$into->id, $from->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        [$into, $from] = [$locked[$into->id], $locked[$from->id]];

        $known = $this->events($into->id);
        $knownIds = $known->pluck('event_id')->filter()->flip();
        $openedStages = $known->where('type', ProgressionStateService::EVENT_STAGE)->pluck('stage_number')->flip();
        $new = $this->events($from->id)->reject(fn (stdClass $event) => $event->event_id !== null && $knownIds->has($event->event_id)
            || $event->type === ProgressionStateService::EVENT_STAGE && $openedStages->has($event->stage_number));

        $this->uniteDeliveries($into->id, $from->id, $new);
        $this->insertEvents($into->id, $credited ? $new : $this->carried($new));

        $goals = DB::table('progression_milestones')->where('progression_id', $from->id)->orderBy('id')->get()
            ->map(fn (stdClass $goal) => [
                'progression_id' => $into->id,
                'milestone_key' => $goal->milestone_key,
                'completed_at' => $goal->completed_at,
                'completed_by' => $credited ? $goal->completed_by : null,
            ]);
        foreach ($goals->chunk(self::INSERT_ROWS) as $rows) {
            DB::table('progression_milestones')->insertOrIgnore($rows->values()->all());
        }

        $this->uniteRows($into, $from);
    }

    private function uniteRows(Progression $into, Progression $from): void
    {
        $stageNumbers = Stage::whereKey([$into->max_stage_id, $from->max_stage_id])->pluck('number', 'id');
        if (($stageNumbers[$from->max_stage_id] ?? 0) > ($stageNumbers[$into->max_stage_id] ?? 0)) {
            $into->max_stage_id = $from->max_stage_id;
        }
        if ($into->open_stage !== null || $from->open_stage !== null) {
            $into->open_stage = max(
                $into->open_stage ?? $stageNumbers[$into->max_stage_id] ?? 1,
                $from->open_stage ?? $stageNumbers[$from->max_stage_id] ?? 1,
            );
        }
        $into->completed_milestones = array_values(array_unique([...$into->completed_milestones ?? [], ...$from->completed_milestones ?? []]));
        $into->current_milestone_id ??= $from->current_milestone_id;
        $into->is_public = $into->is_public && $from->is_public;
        // The union may open a stage neither side had: the next read evaluates it again.
        $into->evaluated_version = null;
        $into->save();
    }

    /** @param  Collection<int, stdClass>  $new  the events of `$fromId` that `$intoId` does not have */
    private function uniteDeliveries(int $intoId, int $fromId, Collection $new): void
    {
        $added = [];
        foreach ($new->whereIn('type', self::DELIVERY_TYPES) as $event) {
            $payload = json_decode((string) $event->payload, true);
            $added[$event->stage_number][$payload['item']] = ($added[$event->stage_number][$payload['item']] ?? 0) + (int) $payload['count'];
        }
        $current = [];
        foreach (DB::table('progression_deliveries')->where('progression_id', $intoId)->get() as $row) {
            $current[$row->stage_number][$row->item] = (int) $row->count;
        }
        $stages = $this->snapshots->current()->stages ?? [];

        foreach (DB::table('progression_deliveries')->where('progression_id', $fromId)->orderBy('id')->get() as $row) {
            $before = $current[$row->stage_number][$row->item] ?? 0;
            $sum = $before + ($added[$row->stage_number][$row->item] ?? 0);
            $need = array_column($stages[$row->stage_number]['module'] ?? [], 'count', 'item')[$row->item] ?? $sum;
            DB::table('progression_deliveries')->updateOrInsert(
                ['progression_id' => $intoId, 'stage_number' => $row->stage_number, 'item' => $row->item],
                ['count' => max($before, (int) $row->count, min($sum, $need))],
            );
        }
    }

    /** @return Collection<int, stdClass> */
    private function events(int $progressionId): Collection
    {
        return DB::table('progression_events')->where('progression_id', $progressionId)->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, stdClass>  $events
     * @return Collection<int, stdClass>
     */
    private function carried(Collection $events): Collection
    {
        return $events->whereIn('type', self::DELIVERY_TYPES)
            ->map(fn (stdClass $event) => (object) [...(array) $event, 'type' => ProgressionStateService::EVENT_CARRIED, 'actor' => null]);
    }

    /** @param  Collection<int, stdClass>  $events */
    private function insertEvents(int $progressionId, Collection $events): void
    {
        foreach ($events->chunk(self::INSERT_ROWS) as $chunk) {
            DB::table('progression_events')->insert($chunk->map(function (stdClass $event) use ($progressionId) {
                $row = [...(array) $event, 'progression_id' => $progressionId];
                unset($row['id']);

                return $row;
            })->values()->all());
        }
    }
}
