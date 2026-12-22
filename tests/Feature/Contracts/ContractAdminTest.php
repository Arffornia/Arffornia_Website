<?php

namespace Tests\Feature\Contracts;

use App\Contracts\ContractEngine;
use App\Models\OrbitalContract;
use App\Models\PendingReward;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

class ContractAdminTest extends ContractTestCase
{
    private const CUSTOM = [
        'name_en' => 'Lamps for the plaza', 'name_fr' => 'Des lampes pour la place', 'brief_en' => 'It is dark up there.', 'brief_fr' => 'Il fait noir là-haut.',
        'item' => 'minecraft:lantern', 'crate_size' => 8, 'decor' => 'minecraft:sea_lantern',
    ];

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
            ->assertSee('Bread for the orbital crew')->assertSee('goal of 15 crates for 3 active player(s)');
    }

    public function test_a_picked_contract_opens_on_monday_then_the_order_goes_on_from_it(): void
    {
        $this->asAdmin()->put('/admin/contracts/next', ['key' => 'furnace_bricks'])->assertRedirect(route('admin.contracts.index'));
        $this->asAdmin()->put('/admin/contracts/next', ['key' => 'hull_alloy'])->assertRedirect();

        $this->runAt('2026-12-14 18:00');

        $this->assertSame('hull_alloy', $this->live()->key);
        $this->assertSame(1, OrbitalContract::count());
        $this->assertSame('furnace_bricks', app(ContractEngine::class)->next()->key);
    }

    public function test_going_back_to_the_order_drops_the_choice(): void
    {
        $this->asAdmin()->put('/admin/contracts/next', ['key' => 'hull_alloy']);
        $this->asAdmin()->put('/admin/contracts/next', ['key' => ''])->assertRedirect();

        $this->assertSame('crew_bread', app(ContractEngine::class)->next()->key);
    }

    public function test_a_written_contract_opens_with_the_usual_reward_and_does_not_move_the_order(): void
    {
        $this->asAdmin()->post('/admin/contracts/next', self::CUSTOM)->assertSessionHasNoErrors();

        $this->runAt('2026-12-14 18:00');

        $contract = $this->live();
        $this->assertSame(['minecraft:lantern', 8, 'Des lampes pour la place'], [$contract->item, $contract->crate_size, $contract->name['fr']]);
        $this->assertSame([['type' => 'currency', 'amount' => 150], ['type' => 'item', 'item' => 'minecraft:sea_lantern', 'count' => 32]], $contract->reward);
        $this->assertSame('crew_bread', app(ContractEngine::class)->next()->key);
    }

    #[DataProvider('mistakes')]
    public function test_a_contract_with_a_mistake_is_refused(array $change): void
    {
        $this->asAdmin()->post('/admin/contracts/next', [...self::CUSTOM, ...$change])->assertSessionHasErrors(array_key_first($change));

        $this->assertSame(0, OrbitalContract::count());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function mistakes(): array
    {
        return ['an unknown item' => [['item' => 'minecraft:bred']], 'no namespace' => [['decor' => 'lantern']], 'an empty crate' => [['crate_size' => 0]], 'no French name' => [['name_fr' => '']]];
    }

    public function test_opening_now_pays_the_running_contract_and_takes_the_player_count(): void
    {
        app(ContractEngine::class)->openNow('crew_bread', 3);
        $helper = $this->player();
        $this->bring($helper, 1);

        $this->asAdmin()->post('/admin/contracts/open', ['players' => 8])->assertRedirect();
        $this->artisan('contracts:advance');

        $this->assertSame(['station_windows', 40], [$this->live()->key, $this->live()->goal]);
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
