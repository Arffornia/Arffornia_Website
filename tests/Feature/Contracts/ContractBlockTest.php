<?php

namespace Tests\Feature\Contracts;

use App\Models\User;
use Illuminate\Testing\TestResponse;

class ContractBlockTest extends ContractTestCase
{
    /** @var list<User> */
    private array $players;

    protected function setUp(): void
    {
        parent::setUp();
        $this->players = $this->activePlayers(3);
    }

    private function home(string $locale = 'en', ?User $viewer = null): TestResponse
    {
        // The deliveries above ran as the game server; a page visit starts clean.
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        if ($viewer !== null) {
            $this->actingAs($viewer);
        }

        return $this->get('/?locale='.$locale)->assertOk();
    }

    public function test_the_home_page_has_no_contract_while_the_feature_is_off(): void
    {
        $this->runAt('2026-12-14 18:00');
        config(['contracts.enabled' => false]);

        $this->home()->assertDontSee('data-contract=', false)->assertDontSee('contract-block.css', false);
    }

    public function test_before_the_first_contract_the_block_says_when_it_opens(): void
    {
        $this->home('fr')->assertSee('data-contract="none"', false)
            ->assertSee('Prochain contrat : Du pain pour l’équipage, lundi 14 décembre à 18 h (heure de Paris).');
    }

    public function test_the_block_says_what_to_do_how_far_the_group_is_and_what_it_gives(): void
    {
        $this->runAt('2026-12-14 18:00');
        $this->bring($this->players[0], 3);
        $this->bring($this->players[1], 1);

        $this->home()->assertSee('Craft 16 loaves of bread')->assertSee('4 of 15')->assertSee('2 players have helped so far.')
            ->assertSee('150 Arffs')->assertSee('One player counts for 8 shares at most.');
        $this->home('fr')->assertSee('Fabriquer 16 pains')->assertSee('4 sur 15')->assertSee('Un joueur compte pour 8 parts au plus.');
    }

    public function test_a_visitor_reads_totals_and_a_player_reads_only_their_own_share(): void
    {
        $this->runAt('2026-12-14 18:00');
        $this->bring($this->players[0], 3);

        $this->home()->assertDontSee('data-contract-mine', false);
        $this->home('en', $this->players[1])->assertSee('data-contract-mine="0"', false);
        $this->home('en', $this->players[0])->assertSee('data-contract-mine="3"', false)->assertSee('on Monday 21 December at the latest');
    }

    public function test_a_covered_goal_names_the_evening_it_ends(): void
    {
        $this->runAt('2026-12-14 18:00');
        array_map(fn (User $player) => $this->bring($player, 5), $this->players);

        $this->home('fr')->assertSee('Fin mercredi 16 décembre à 20 h');
    }

    public function test_a_completed_contract_tells_a_paid_player_where_the_reward_is(): void
    {
        $this->runAt('2026-12-14 18:00');
        array_map(fn (User $player) => $this->bring($player, 5), $this->players);
        $this->runAt('2026-12-16 20:00');

        $this->home('en', $this->players[0])->assertSee('data-contract="completed"', false)->assertSee('Completed together')
            ->assertSee('/arffornia shop claim_reward')->assertSee('1 contract completed together so far.')
            ->assertDontSee('One is still enough for the reward');
        $this->home('en', $this->player())->assertSee('One is still enough for the reward');
    }
}
