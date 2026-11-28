<?php

namespace Tests\Feature;

use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CheckNewPlayerRemovedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_removed_check_new_player_route_creates_no_user_and_calls_no_mojang_api(): void
    {
        Stage::factory()->create();
        Http::fake();

        $this->getJson('/api/checkNewPlayer/069a79f444e94726a5befca90e38aaf5')->assertNotFound();

        $this->assertSame(0, User::count());
        Http::assertNothingSent();
    }
}
