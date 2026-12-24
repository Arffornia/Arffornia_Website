<?php

namespace Tests\Feature\ProblemReports;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Api\ApiTestCase;

abstract class ProblemReportTestCase extends ApiTestCase
{
    // 1x1 pixel.
    protected const JPEG = '/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==';

    protected User $reporter;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->reporter = $this->player(['name' => 'Steve']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function body(array $overrides = []): array
    {
        return array_merge([
            'id' => (string) Str::uuid(),
            'player_uuid' => $this->reporter->uuid,
            'message' => 'My Smelter stopped and never starts again',
            'context' => [
                'dimension' => 'minecraft:overworld',
                'x' => 120, 'y' => 64, 'z' => -310,
                'held_item' => 'arffornia:wrench',
                'target_block' => 'arffornia:smelter',
                'target_position' => '121 64 -310',
                'machine_state' => 'formed=true, progress=0/200',
                'goal' => 'arffornia:first_alloy',
                'server_mod_version' => '0.1.8',
                'client_mod_version' => '0.1.8',
                'launcher_version' => '5.2.0-beta.7',
                'language' => 'fr_fr',
                'fps' => 58,
                'memory_used_mb' => 3100,
                'memory_max_mb' => 6144,
            ],
            'error_lines' => ['[21:00:01] [Render thread/ERROR]: boom'],
        ], $overrides);
    }

    /** @param  array<string, mixed>  $overrides */
    protected function report(array $overrides = []): int
    {
        return $this->asService('reward_service')->postJson('/api/problem-reports', $this->body($overrides))
            ->assertCreated()->json('number');
    }
}
