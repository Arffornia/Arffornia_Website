<?php

namespace Tests\Feature\Contracts;

use App\Contracts\ContractEngine;
use App\Models\User;
use Illuminate\Testing\TestResponse;

class ContractPageTest extends ContractTestCase
{
    private function page(?User $viewer = null, string $locale = 'en', string $query = ''): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $request = $this->flushHeaders()->withUnencryptedCookie('locale', $locale);

        return ($viewer === null ? $request : $request->actingAs($viewer, 'web'))->get('/contract'.$query);
    }

    public function test_without_a_contract_the_page_says_when_the_next_one_opens(): void
    {
        $this->page()->assertOk()->assertSee('Next contract: Bread for the orbital crew, Monday 14 December at 6 pm')->assertSee('No contract completed yet');
        $this->page(locale: 'fr')->assertSee('lundi 14 décembre à 18 h')->assertSee('Aucun contrat rempli pour l’instant');
    }

    public function test_the_page_shows_the_running_contract_and_names_nobody(): void
    {
        app(ContractEngine::class)->openNow('crew_bread', 3);
        $helper = $this->player(['name' => 'Zoe']);
        $this->bring($helper, 2);

        $this->page()->assertSee('Craft 16 loaves of bread')->assertSee('2 of 15')->assertDontSee('Zoe')->assertDontSee('data-contract-mine', false);
        $this->page($this->player())->assertDontSee('Zoe')->assertSee('data-contract-mine="0"', false);
        $this->page($helper)->assertSee('data-contract-mine="2"', false);
    }

    public function test_the_archive_lists_completed_contracts_only_twelve_a_page(): void
    {
        $engine = app(ContractEngine::class);
        for ($i = 0; $i < 13; $i++) {
            $engine->openNow('crew_bread', 3)->update(['completed_at' => now()->subWeeks($i)]);
        }
        $engine->openNow('quiet_nights', 3);
        $engine->openNow('logbook_paper', 3);

        $first = $this->page()->assertOk()->assertDontSee('Quiet nights');
        $this->assertSame(12, substr_count($first->getContent(), 'data-contract-past='));
        $this->assertSame(1, substr_count($this->page(query: '?page=2')->getContent(), 'data-contract-past='));
    }

    public function test_the_archive_agrees_with_the_count_of_the_block(): void
    {
        app(ContractEngine::class)->openNow('crew_bread', 3)->update(['status' => 'completed', 'completed_at' => now()]);

        $this->page()->assertSee('1 contract completed together so far.')->assertSee('data-contract-past=', false)->assertDontSee('No contract completed yet');
        $this->page(query: '?page=5')->assertDontSee('No contract completed yet');
    }

    public function test_page_and_menu_entry_are_absent_while_the_feature_is_off(): void
    {
        $this->page()->assertSee(route('contract'), false);
        config(['contracts.enabled' => false]);

        $this->page()->assertNotFound()->assertDontSee(route('contract'), false);
        $this->get('/')->assertOk()->assertDontSee('/contract', false);
    }
}
