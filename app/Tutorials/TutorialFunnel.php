<?php

namespace App\Tutorials;

use App\Models\TutorialEvent;
use Illuminate\Support\Collection;

/**
 * The funnel of one tutorial version (spec 023 Telemetry, admin page of spec 019): per step how many players got
 * there, how long they took, how many skipped it and how many quit on it. Players are counted once per step.
 */
class TutorialFunnel
{
    /** @return array<string, list<int>> tutorial id => versions seen, newest first */
    public function versions(): array
    {
        $versions = [];
        $rows = TutorialEvent::whereNotNull('tutorial')->whereNotNull('version')
            ->select('tutorial', 'version')->distinct()->orderBy('tutorial')->orderByDesc('version')->get();
        foreach ($rows as $row) {
            $versions[$row->tutorial][] = (int) $row->version;
        }

        return $versions;
    }

    /** The tutorial and version with the most recent step event: what the page shows first. */
    public function latest(): ?array
    {
        $row = TutorialEvent::whereNotNull('tutorial')->whereNotNull('version')->orderByDesc('occurred_at')->first(['tutorial', 'version']);

        return $row === null ? null : ['tutorial' => $row->tutorial, 'version' => (int) $row->version];
    }

    public function funnel(string $tutorial, int $version): array
    {
        $events = TutorialEvent::where('tutorial', $tutorial)->where('version', $version)
            ->whereIn('event', ['tutorial_started', 'tutorial_step_done', 'tutorial_left', 'tutorial_completed'])
            ->get(['player_uuid', 'event', 'step', 'step_index', 'seconds', 'outcome', 'reason']);

        $players = fn (Collection $rows) => $rows->pluck('player_uuid')->unique();
        $started = $players($events->where('event', 'tutorial_started'));
        $completed = $players($events->where('event', 'tutorial_completed'));
        $stepEvents = $events->whereIn('event', ['tutorial_step_done', 'tutorial_left'])->whereNotNull('step');

        $started = $started->merge($players($stepEvents))->merge($completed)->unique();
        $startedCount = $started->count();

        $steps = [];
        foreach ($stepEvents->groupBy('step') as $step => $rows) {
            $steps[] = ['step' => (string) $step, 'index' => (int) $rows->min('step_index'), 'rows' => $rows];
        }
        usort($steps, fn (array $a, array $b) => [$a['index'], $a['step']] <=> [$b['index'], $b['step']]);

        $funnel = [];
        foreach ($steps as $step) {
            $rows = $step['rows'];
            // Finishing the step before this one is reaching this one, even before any event names it.
            $reached = $step['index'] === 0
                ? $startedCount
                : $players($stepEvents->where('event', 'tutorial_step_done')->where('step_index', '>=', $step['index'] - 1))
                    ->merge($players($stepEvents->where('event', 'tutorial_left')->where('step_index', '>=', $step['index'])))
                    ->merge($completed)->unique()->count();
            $done = $players($rows->where('event', 'tutorial_step_done')->where('outcome', 'done'));
            $skipped = $players($rows->where('event', 'tutorial_step_done')->where('outcome', 'skipped'));
            $quit = $players($rows->where('event', 'tutorial_left'))->diff($completed);
            $passed = $done->merge($skipped)->unique()->count();
            $funnel[] = [
                'step' => $step['step'],
                'index' => $step['index'],
                'reached' => $reached,
                'reached_rate' => $startedCount === 0 ? 0.0 : $reached / $startedCount,
                'done' => $done->count(),
                'skipped' => $skipped->count(),
                'skip_rate' => $passed === 0 ? 0.0 : $skipped->diff($done)->count() / $passed,
                'quit' => $quit->count(),
                'quit_rate' => $reached === 0 ? 0.0 : $quit->count() / $reached,
                'median_seconds' => $this->median($rows->where('event', 'tutorial_step_done')->where('outcome', 'done')->pluck('seconds')->filter(fn ($s) => $s !== null)->all()),
            ];
        }

        return [
            'tutorial' => $tutorial,
            'version' => $version,
            'started' => $startedCount,
            'completed' => $completed->count(),
            'completion_rate' => $startedCount === 0 ? 0.0 : $completed->count() / $startedCount,
            'skipped_tutorial' => $players($events->where('event', 'tutorial_left')->where('reason', 'skip_tutorial'))->count(),
            'median_total_seconds' => $this->median($events->where('event', 'tutorial_completed')->pluck('seconds')->filter(fn ($s) => $s !== null)->all()),
            'steps' => $funnel,
        ];
    }

    /** @param list<int> $values */
    private function median(array $values): ?int
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $middle = intdiv(count($values), 2);

        return (int) (count($values) % 2 === 1 ? $values[$middle] : round(($values[$middle - 1] + $values[$middle]) / 2));
    }
}
