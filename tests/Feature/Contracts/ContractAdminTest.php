<?php

namespace Tests\Feature\Contracts;

use App\Contracts\ContractEngine;
use App\Models\OrbitalContract;
use App\Models\PendingReward;
use App\Models\User;

class ContractAdminTest extends ContractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->activePlayers(3);
    }

    private function asAdmin(): static
    {
        return $this->actingAs(User::factory()->create(['role' => 'user,admin']))->withUnencryptedCookie('locale', 'en');
    }

    public function test_the_page_shows_what_opens_next_without_any_action(): void
    {
        $this->asAdmin()->get('/admin/contracts')->assertOk()->assertSee('No contract is running.')
            ->assertSee('Bread for the orbital crew')->assertSee('goal of 15 shares for 3 active player(s)');
    }

    public function test_a_picked_contract_opens_on_monday_then_the_order_goes_on_from_it(): void
    {
        $this->asAdmin()->put('/admin/contracts/next', ['key' => 'logbook_paper'])->assertRedirect(route('admin.contracts.index'));
        $this->asAdmin()->put('/admin/contracts/next', ['key' => 'quiet_nights'])->assertRedirect();

        $this->runAt('2026-12-14 18:00');

        $this->assertSame('quiet_nights', $this->live()->key);
        $this->assertSame(1, OrbitalContract::count());
        $this->assertSame('logbook_paper', app(ContractEngine::class)->next()->key);
    }

    public function test_going_back_to_the_order_drops_the_choice(): void
    {
        $this->asAdmin()->put('/admin/contracts/next', ['key' => 'quiet_nights']);
        $this->asAdmin()->put('/admin/contracts/next', ['key' => ''])->assertRedirect();

        $this->assertSame('crew_bread', app(ContractEngine::class)->next()->key);
    }

    public function test_a_contract_outside_the_catalogue_is_refused(): void
    {
        $this->asAdmin()->put('/admin/contracts/next', ['key' => 'free_diamonds'])->assertSessionHasErrors('key');

        $this->assertSame(0, OrbitalContract::count());
    }

    public function test_opening_now_pays_the_running_contract_and_takes_the_player_count(): void
    {
        app(ContractEngine::class)->openNow('crew_bread', 3);
        $helper = $this->player();
        $this->bring($helper, 1);

        $this->asAdmin()->post('/admin/contracts/open', ['players' => 8])->assertRedirect();
        $this->artisan('contracts:advance');

        $this->assertSame(['quiet_nights', 40], [$this->live()->key, $this->live()->goal]);
        $this->assertSame(1, PendingReward::where('user_id', $helper->id)->count());
    }

    public function test_closing_leaves_no_contract_running(): void
    {
        app(ContractEngine::class)->openNow('crew_bread', 3);

        $this->asAdmin()->post('/admin/contracts/close')->assertRedirect();

        $this->assertNull(app(ContractEngine::class)->live());
    }

    public function test_players_cannot_reach_it_and_it_is_absent_while_the_feature_is_off(): void
    {
        $this->actingAs($this->player())->post('/admin/contracts/open')->assertForbidden();
        config(['contracts.enabled' => false]);

        $this->asAdmin()->get('/admin/contracts')->assertNotFound();
        $this->asAdmin()->get('/admin')->assertOk()->assertDontSee('/admin/contracts', false);
        $this->assertSame(0, OrbitalContract::count());
    }
}
