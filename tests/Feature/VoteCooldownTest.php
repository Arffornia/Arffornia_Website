<?php

namespace Tests\Feature;

use App\Models\Stage;
use App\Models\User;
use App\Models\Vote;
use App\Services\VoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class VoteCooldownTest extends TestCase
{
    use RefreshDatabase;

    public function test_vote_during_cooldown_is_refused_with_the_time_left_without_ago_or_from_now(): void
    {
        config(['site.private_beta' => false]);
        $this->travelTo(now()->startOfHour());
        Stage::factory()->create();
        $user = User::factory()->create();
        Vote::factory()->create(['user_id' => $user->id, 'site' => 'smc', 'created_at' => now()->subHours(2)]);

        $result = app(VoteService::class)->verifyAndReward($user, 'smc', Request::create('/'));

        $this->assertFalse($result['success']);
        $this->assertSame(__('messages.vote.cooldown', ['time' => '22 hours']), $result['message']);
    }
}
