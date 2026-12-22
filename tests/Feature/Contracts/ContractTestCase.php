<?php

namespace Tests\Feature\Contracts;

use App\Models\OrbitalContract;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\ApiTestCase;

abstract class ContractTestCase extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['contracts.enabled' => true]);
        $this->travelToParis('2026-12-14 12:00');
    }

    protected function travelToParis(string $wallTime): void
    {
        Carbon::setTestNow(Carbon::parse($wallTime, 'Europe/Paris')->utc());
    }

    /** Moves to a Paris wall time and runs what the scheduler runs. */
    protected function runAt(string $wallTime): void
    {
        $this->travelToParis($wallTime);
        $this->artisan('contracts:advance')->assertSuccessful();
    }

    /** @return list<User> */
    protected function activePlayers(int $count, int $seconds = 1800): array
    {
        $players = [];
        for ($i = 0; $i < $count; $i++) {
            $players[] = $player = $this->player();
            $this->play($player, $seconds);
        }

        return $players;
    }

    protected function play(User $player, int $seconds, ?string $day = null): void
    {
        DB::table('player_playtime')->insert(['user_id' => $player->id, 'day' => $day ?? now('UTC')->toDateString(), 'seconds' => $seconds]);
    }

    protected function live(): OrbitalContract
    {
        return OrbitalContract::where('live', 1)->sole();
    }

    /** @return array<string, mixed> */
    protected function delivery(User $player, int $crates, array $with = []): array
    {
        return [
            'id' => (string) Str::uuid(),
            'contract_id' => $with['contract_id'] ?? $this->live()->id,
            'player_uuid' => $player->uuid,
            'crates' => $crates,
            'occurred_at' => now()->getTimestampMs(),
            ...$with,
        ];
    }

    protected function send(array ...$deliveries): TestResponse
    {
        return $this->asService('reward_service')->postJson('/api/contracts/deliveries', ['deliveries' => $deliveries]);
    }

    protected function bring(User $player, int $crates, array $with = []): TestResponse
    {
        return $this->send($this->delivery($player, $crates, $with))->assertOk();
    }
}
