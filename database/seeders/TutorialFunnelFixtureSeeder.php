<?php

namespace Database\Seeders;

use App\Models\TutorialEvent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Deterministic funnel events (spec 023 Telemetry) for the funnel page tests and its Playwright screenshots:
 * twenty players on version 2 of `new_player`, six of whom finish, and three on the older version 1.
 */
class TutorialFunnelFixtureSeeder extends Seeder
{
    public const TUTORIAL = 'arffornia:new_player';

    public const STEPS = ['pick_goal', 'place_generator', 'first_power', 'craft_plate', 'deliver'];

    /** Step index each of the twenty players stops at; 5 means they finished. */
    public const STOPS = [0, 0, 1, 1, 1, 2, 2, 2, 2, 2, 2, 3, 3, 4, 5, 5, 5, 5, 5, 5];

    public function run(): void
    {
        $now = Carbon::now();
        foreach (self::STOPS as $i => $stop) {
            $this->player($i + 1, 2, $stop, $now->copy()->subDays($i % 20)->subHours($i), in_array($i + 1, [14, 15], true), $i === 3);
        }
        foreach ([2, 4, 5] as $i => $stop) {
            $this->player(100 + $i, 1, $stop, $now->copy()->subDays(60 + $i), false, false);
        }
    }

    private function player(int $n, int $version, int $stop, Carbon $at, bool $skipsCraft, bool $skipsTutorial): void
    {
        $uuid = sprintf('%032x', 0xA0000 + $n);
        $base = ['player_uuid' => $uuid, 'tutorial' => self::TUTORIAL, 'version' => $version];
        $clock = $at->copy();
        $emit = function (string $event, array $fields) use ($base, &$clock) {
            $clock = $clock->copy()->addSeconds(5);
            TutorialEvent::create([...$base, 'event_id' => (string) Str::uuid(), 'event' => $event, 'occurred_at' => $clock, 'created_at' => $clock, ...$fields]);
        };

        $emit('tutorial_started', ['entry' => $n % 3 === 0 ? 'gate' : 'card', 'party_size' => 1 + $n % 2]);
        $total = 0;
        foreach (self::STEPS as $index => $step) {
            if ($index >= $stop) {
                break;
            }
            $skipped = $skipsCraft && $step === 'craft_plate';
            $seconds = 20 + 15 * $index + ($n % 5) * 7;
            $total += $seconds;
            $emit('tutorial_step_done', ['step' => $step, 'step_index' => $index, 'seconds' => $seconds, 'outcome' => $skipped ? 'skipped' : 'done']);
        }
        if ($stop === count(self::STEPS)) {
            $emit('tutorial_completed', ['seconds' => $total]);

            return;
        }
        $emit('tutorial_left', [
            'step' => self::STEPS[$stop],
            'step_index' => $stop,
            'reason' => $skipsTutorial ? 'skip_tutorial' : ($n % 2 === 0 ? 'leave' : 'disconnect'),
        ]);
    }
}
