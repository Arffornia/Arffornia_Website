<?php

namespace Tests\Feature\Economy;

use App\Economy\Wallet;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\Feature\Api\ApiTestCase;

class WalletApiTest extends ApiTestCase
{
    private function funded(int $balance = 500): User
    {
        $player = $this->player(['money' => 0]);
        app(Wallet::class)->credit($player, $balance, Wallet::REASON_START, "start:{$player->uuid}");

        return $player->fresh();
    }

    public function test_the_game_server_reads_the_balance_and_recent_entries(): void
    {
        $player = $this->funded();

        $this->asService('reward_service')->getJson("/api/players/{$player->uuid}/wallet")
            ->assertOk()
            ->assertJsonPath('balance', 500)
            ->assertJsonPath('entries.0.reason', 'start')
            ->assertJsonPath('entries.0.delta', 500)
            ->assertJsonStructure(['balance', 'entries' => [['id', 'delta', 'reason', 'created_at']]]);
    }

    public function test_the_owner_reads_their_wallet_and_another_player_cannot(): void
    {
        $player = $this->funded();
        $other = $this->player();

        $this->actingAs($player)->getJson("/api/players/{$player->uuid}/wallet")->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($other)->getJson("/api/players/{$player->uuid}/wallet")->assertForbidden();
    }

    public function test_a_service_without_the_game_server_role_cannot_read_a_wallet(): void
    {
        $player = $this->funded();

        $this->asService('progression_editor')->getJson("/api/players/{$player->uuid}/wallet")->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson("/api/players/{$player->uuid}/wallet")->assertUnauthorized();
    }

    public function test_login_earns_once_a_day_whatever_key_the_caller_sends(): void
    {
        Carbon::setTestNow('2026-12-08 12:00:00');
        $player = $this->funded();

        $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/wallet/earn", ['source' => 'login', 'idempotency_key' => 'login-aaaa1'])
            ->assertOk()->assertJsonPath('granted', 50)->assertJsonPath('balance', 550);
        $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/wallet/earn", ['source' => 'login', 'idempotency_key' => 'login-bbbb2'])
            ->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('balance', 550);

        Carbon::setTestNow('2026-12-09 12:00:00');
        $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/wallet/earn", ['source' => 'login', 'idempotency_key' => 'login-cccc3'])
            ->assertOk()->assertJsonPath('balance', 600);
    }

    public function test_market_earnings_follow_the_item_rate_and_the_daily_cap(): void
    {
        Carbon::setTestNow('2026-12-08 12:00:00');
        $player = $this->funded(0);
        $earn = fn (int $count, string $key) => $this->asService('reward_service')
            ->postJson("/api/players/{$player->uuid}/wallet/earn", ['source' => 'market', 'count' => $count, 'idempotency_key' => $key]);

        $earn(800, 'market-0001')->assertOk()->assertJsonPath('granted', 100);
        $earn(800, 'market-0001')->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('balance', 100);
        $earn(7, 'market-0002')->assertOk()->assertJsonPath('granted', 0);
        $earn(8000, 'market-0003')->assertOk()->assertJsonPath('granted', 200);
        $earn(8000, 'market-0004')->assertOk()->assertJsonPath('granted', 0)->assertJsonPath('balance', 300);
    }

    public function test_earn_is_for_the_game_server_only(): void
    {
        $player = $this->funded();
        $body = ['source' => 'login', 'idempotency_key' => 'login-aaaa1'];

        $this->actingAs($player)->postJson("/api/players/{$player->uuid}/wallet/earn", $body)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->asService('progression_editor')->postJson("/api/players/{$player->uuid}/wallet/earn", $body)->assertForbidden();
        $this->asService('admin')->postJson("/api/players/{$player->uuid}/wallet/earn", $body)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->actingAs($this->player(['role' => 'user,admin']))->postJson("/api/players/{$player->uuid}/wallet/earn", $body)->assertForbidden();
    }

    public function test_an_admin_service_account_cannot_grant_and_a_reused_key_is_a_conflict(): void
    {
        $player = $this->funded();
        $admin = $this->player(['role' => 'user,admin']);

        $this->asService('admin')->postJson("/api/admin/players/{$player->uuid}/wallet/grant", ['amount' => 10, 'note' => 'Svc', 'idempotency_key' => 'grant-0009'])
            ->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->actingAs($admin)->postJson("/api/admin/players/{$player->uuid}/wallet/grant", ['amount' => 10, 'note' => 'One', 'idempotency_key' => 'grant-0010'])->assertOk();
        $this->actingAs($admin)->postJson("/api/admin/players/{$player->uuid}/wallet/grant", ['amount' => 20, 'note' => 'Two', 'idempotency_key' => 'grant-0010'])->assertStatus(409);
    }

    public function test_earn_refuses_an_unknown_source_and_a_missing_key(): void
    {
        $player = $this->funded();

        $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/wallet/earn", ['source' => 'quest', 'idempotency_key' => 'quest-0001'])->assertUnprocessable();
        $this->asService('reward_service')->postJson("/api/players/{$player->uuid}/wallet/earn", ['source' => 'login'])->assertUnprocessable();
    }

    public function test_an_admin_grant_needs_a_note_and_is_logged_with_the_admin(): void
    {
        $player = $this->funded();
        $admin = $this->player(['role' => 'user,admin']);

        $this->actingAs($admin)->postJson("/api/admin/players/{$player->uuid}/wallet/grant", ['amount' => 250, 'idempotency_key' => 'grant-0001'])
            ->assertUnprocessable();
        $this->actingAs($admin)->postJson("/api/admin/players/{$player->uuid}/wallet/grant", ['amount' => 250, 'note' => 'Build contest', 'idempotency_key' => 'grant-0001'])
            ->assertOk()->assertJsonPath('balance', 750);

        $this->assertDatabaseHas('money_ledger', ['user_id' => $player->id, 'reason' => 'admin', 'actor_id' => $admin->id, 'note' => 'Build contest']);
    }

    public function test_an_admin_correction_cannot_go_below_zero_and_players_cannot_grant(): void
    {
        $player = $this->funded();
        $admin = $this->player(['role' => 'user,admin']);

        $this->actingAs($admin)->postJson("/api/admin/players/{$player->uuid}/wallet/grant", ['amount' => -501, 'note' => 'Mistake', 'idempotency_key' => 'grant-0002'])
            ->assertStatus(409);
        $this->app['auth']->forgetGuards();
        $this->actingAs($player)->postJson("/api/admin/players/{$player->uuid}/wallet/grant", ['amount' => 1, 'note' => 'Myself', 'idempotency_key' => 'grant-0003'])
            ->assertForbidden();
    }
}
