<?php

namespace Tests\Feature\Api;

use PHPUnit\Framework\Attributes\DataProvider;

class ProgressionInvalidPlayerTest extends ApiTestCase
{
    public static function playerRoutes(): array
    {
        return [
            'list' => ['/api/progression/list'],
            'remove' => ['/api/progression/remove'],
            'reset' => ['/api/progression/reset'],
            'set-target' => ['/api/progression/set-target'],
        ];
    }

    #[DataProvider('playerRoutes')]
    public function test_a_malformed_player_uuid_returns_422(string $route): void
    {
        $this->asService('admin')
            ->postJson($route, ['player_uuid' => 'not-a-uuid'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('player_uuid');
    }

    #[DataProvider('playerRoutes')]
    public function test_a_missing_player_uuid_returns_422(string $route): void
    {
        $this->asService('admin')
            ->postJson($route, [])
            ->assertStatus(422);
    }

    public function test_an_unknown_player_still_returns_404(): void
    {
        $this->asService('admin')
            ->postJson('/api/progression/list', ['player_uuid' => str_repeat('a', 32)])
            ->assertNotFound();
    }
}
