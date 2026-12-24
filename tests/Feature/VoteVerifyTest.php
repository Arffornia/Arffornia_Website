<?php

namespace Tests\Feature;

use App\Models\PendingReward;
use App\Models\Stage;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class VoteVerifyTest extends TestCase
{
    use RefreshDatabase;

    private const SITE_API = 'www.serveurs-minecraft.org/*';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
        $this->user = User::factory()->create();
        config(['site.private_beta' => false, 'services.smc.server_id' => '1']);
    }

    public function test_a_confirmed_vote_gives_one_reward(): void
    {
        Http::fake([self::SITE_API => Http::response(['votes' => 1])]);

        $this->verify()->assertOk()->assertJson(['success' => true]);

        $this->assertSame([1, 1], $this->votesAndRewards());
    }

    public function test_a_second_check_that_overlaps_the_first_gives_no_second_reward(): void
    {
        $overlapping = null;
        Http::fake([self::SITE_API => function () use (&$overlapping) {
            if ($overlapping === null) {
                $overlapping = false;
                $overlapping = $this->verify();
            }

            return Http::response(['votes' => 1]);
        }]);

        $first = $this->verify();

        $overlapping->assertOk();
        $first->assertUnprocessable()->assertJson(['success' => false]);
        $this->assertSame([1, 1], $this->votesAndRewards());
    }

    public function test_a_check_is_refused_without_asking_the_voting_site_while_votes_are_closed(): void
    {
        config(['site.private_beta' => true]);
        Http::fake([self::SITE_API => Http::response(['votes' => 1])]);

        $this->verify()->assertUnprocessable()->assertExactJson(['success' => false, 'message' => __('vote.closed', locale: 'en')]);

        Http::assertNothingSent();
        $this->assertSame([0, 0], $this->votesAndRewards());
    }

    private function verify(): TestResponse
    {
        return $this->actingAs($this->user)->withHeader('Accept-Language', 'en')->postJson('/vote/verify', ['site' => 'smc']);
    }

    /** @return array{int, int} */
    private function votesAndRewards(): array
    {
        return [Vote::where('user_id', $this->user->id)->count(), PendingReward::where('user_id', $this->user->id)->count()];
    }
}
