<?php

namespace Tests\Feature\Contracts;

use App\Contracts\ContractEngine;
use App\Models\OrbitalContract;
use App\Models\User;
use Illuminate\Testing\TestResponse;

class ContractPageTest extends ContractTestCase
{
    private function page(?User $viewer = null, string $locale = 'en', string $query = ''): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $request = $this->flushHeaders()->withUnencryptedCookie('locale', $locale);

        return ($viewer === null ? $request : $request->actingAs($viewer))->get('/contract'.$query);
    }

    public function test_without_a_contract_the_page_says_when_the_next_one_opens(): void
    {
        $this->page()->assertOk()->assertSee('No contract at the moment')->assertSee('It opens on Monday 14 December at 6 pm, Paris time.')->assertSee('No contract finished yet');
        $this->page(locale: 'fr')->assertSee('Pas de contrat en ce moment')->assertSee('Elle ouvre le lundi 14 décembre à 18 h, heure de Paris.');
    }

    public function test_the_page_shows_the_running_contract_in_both_languages(): void
    {
        app(ContractEngine::class)->openNow('crew_bread', 3);
        $this->bring($this->player(), 4);

        $this->page()->assertOk()->assertSee('Bread for the orbital crew')->assertSee('16 × Bread')->assertSee('4 of 15')
            ->assertSee('4 crates in the hold')->assertSee('11 crates to bring')->assertSee('Tonight at 8 pm')->assertSee('150 Arffs');
        $this->page(locale: 'fr')->assertSee('Du pain pour')->assertSee('4 sur 15')->assertSee('4 caisses dans la soute')->assertSee('Ce soir à 20 h');

        $this->travelToParis('2026-12-14 20:30');
        $this->page()->assertSee('Tomorrow at 8 pm');
    }

    public function test_a_player_sees_their_own_crates_and_nobody_is_named(): void
    {
        app(ContractEngine::class)->openNow('crew_bread', 3);
        $helper = $this->player(['name' => 'Zoe']);
        $this->bring($helper, 2);

        $this->page()->assertDontSee('Zoe')->assertDontSee('data-contract-mine', false);
        $this->page($this->player())->assertDontSee('Zoe')->assertSee('You have not brought a crate yet');
        $this->page($helper)->assertSee('You brought 2 crates');
    }

    public function test_a_completed_contract_still_invites_a_first_crate(): void
    {
        app(ContractEngine::class)->openNow('crew_bread', 3)->update(['status' => 'completed', 'delivered' => 16, 'lifted' => 15, 'completed_at' => now()]);

        $this->page($this->player())->assertSee('Goal reached')->assertSee('one crate still earns you the whole reward')->assertSee('Plus 1 extra crate')->assertSee('Last launch')->assertDontSee('Next launch');
    }

    public function test_the_archive_lists_finished_contracts_only_twelve_a_page(): void
    {
        $engine = app(ContractEngine::class);
        for ($i = 0; $i < 13; $i++) {
            $engine->openNow('crew_bread', 3)->update(['completed_at' => now()->subWeeks($i)]);
        }
        $engine->openNow('hull_alloy', 3);
        $engine->openNow('station_windows', 3);

        $first = $this->page()->assertOk()->assertDontSee('Alloy for the hull');
        $this->assertSame(12, substr_count($first->getContent(), 'data-contract-past='));
        $this->assertSame(1, substr_count($this->page(query: '?page=2')->getContent(), 'data-contract-past='));
        $this->assertSame(1, OrbitalContract::where('live', 1)->count());
    }

    public function test_page_and_menu_entry_are_absent_while_the_feature_is_off(): void
    {
        $this->page()->assertSee(route('contract'), false);
        config(['contracts.enabled' => false]);

        $this->page()->assertNotFound()->assertDontSee(route('contract'), false);
        $this->get('/')->assertOk()->assertDontSee('/contract', false);
    }
}
