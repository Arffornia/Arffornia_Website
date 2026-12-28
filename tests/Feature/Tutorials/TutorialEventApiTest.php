<?php

namespace Tests\Feature\Tutorials;

use App\Models\TutorialEvent;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\ApiTestCase;

class TutorialEventApiTest extends ApiTestCase
{
    private function event(array $overrides = []): array
    {
        return [
            'id' => (string) Str::uuid(),
            'player_uuid' => str_repeat('a', 32),
            'event' => 'tutorial_step_done',
            'occurred_at' => now()->subMinute()->toIso8601String(),
            'tutorial' => 'arffornia:new_player',
            'version' => 1,
            'step' => 'pick_goal',
            'step_index' => 0,
            'seconds' => 42,
            'outcome' => 'done',
            ...$overrides,
        ];
    }

    private function send(array $events)
    {
        return $this->asService('progression_editor')->postJson('/api/tutorial/events', ['events' => $events]);
    }

    public function test_a_batch_is_recorded_and_every_id_is_acknowledged(): void
    {
        $first = $this->event();
        $second = $this->event(['event' => 'tutorial_left', 'outcome' => null, 'seconds' => null, 'reason' => 'leave']);

        $response = $this->send([$first, $second]);

        $response->assertOk()->assertJsonPath('accepted', [$first['id'], $second['id']]);
        $this->assertDatabaseHas('tutorial_events', ['event_id' => $first['id'], 'step' => 'pick_goal', 'seconds' => 42, 'outcome' => 'done']);
        $this->assertDatabaseHas('tutorial_events', ['event_id' => $second['id'], 'reason' => 'leave']);
    }

    public function test_the_same_event_sent_twice_is_recorded_once_and_acknowledged_both_times(): void
    {
        $event = $this->event();

        $this->send([$event])->assertOk();
        $again = $this->send([$event]);

        $again->assertOk()->assertJsonPath('accepted', [$event['id']]);
        $this->assertSame(1, TutorialEvent::count());
    }

    public function test_one_invalid_event_does_not_lose_the_others(): void
    {
        $good = $this->event();
        $bad = $this->event(['event' => 'chat_message']);

        $response = $this->send([$bad, $good]);

        $response->assertOk()->assertJsonPath('accepted', [$bad['id'], $good['id']])->assertJsonPath('refused', [$bad['id']]);
        $this->assertSame([$good['id']], TutorialEvent::pluck('event_id')->all());
    }

    public function test_an_event_without_a_valid_id_refuses_the_whole_batch(): void
    {
        $this->send([$this->event(), $this->event(['id' => 'nope'])])->assertUnprocessable();

        $this->assertSame(0, TutorialEvent::count());
    }

    #[DataProvider('entriesOfTheGame')]
    public function test_every_way_the_game_starts_a_tutorial_is_recorded(string $entry): void
    {
        $event = $this->event(['event' => 'tutorial_started', 'outcome' => null, 'entry' => $entry, 'party_size' => 1]);

        $this->send([$event])->assertOk();

        $this->assertDatabaseHas('tutorial_events', ['event_id' => $event['id'], 'entry' => $entry]);
    }

    public static function entriesOfTheGame(): array
    {
        $entries = ['card', 'gate', 'command', 'menu', 'resume', 'queue', 'tour', 'lesson', 'plot', 'login', 'admin', 'bot'];

        return array_combine($entries, array_map(fn (string $entry) => [$entry], $entries));
    }

    public function test_free_text_fields_are_not_accepted_or_stored(): void
    {
        $this->send([$this->event(['message' => 'hello', 'x' => 12, 'z' => -4])])->assertOk();

        $this->assertSame([], array_intersect(['message', 'x', 'z'], array_keys(TutorialEvent::first()->getAttributes())));
    }

    public function test_an_event_dated_in_the_future_is_refused(): void
    {
        $event = $this->event(['occurred_at' => now()->addHour()->toIso8601String()]);

        $this->send([$event])->assertOk()->assertJsonPath('refused', [$event['id']]);

        $this->assertSame(0, TutorialEvent::count());
    }

    public function test_a_player_without_the_service_role_is_refused(): void
    {
        $this->actingAs($this->player(), 'sanctum')->postJson('/api/tutorial/events', ['events' => [$this->event()]])->assertForbidden();
    }

    public function test_an_anonymous_call_is_refused(): void
    {
        $this->postJson('/api/tutorial/events', ['events' => [$this->event()]])->assertUnauthorized();
    }
}
