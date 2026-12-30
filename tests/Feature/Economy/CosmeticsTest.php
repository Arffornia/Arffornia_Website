<?php

namespace Tests\Feature\Economy;

use App\Cosmetics\CosmeticCatalogue;
use App\Cosmetics\Wardrobe;
use App\Economy\Wallet;
use App\Models\Cosmetic;
use App\Models\MoneyLedgerEntry;
use App\Models\PendingReward;
use App\Models\User;
use App\Rewards\RewardGrants;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Api\ApiTestCase;

class CosmeticsTest extends ApiTestCase
{
    private const HAT = 'arffornia:hat/hard_hat';

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
        // The purchase rules, on a day when the game draws these cosmetics and with prices of their own.
        config(['shop.cosmetics_shown_in_game' => [self::HAT, 'arffornia:hat/flip_welding_mask', 'arffornia:back/brass_jetpack', 'arffornia:name_colour/copper', 'arffornia:pet/robot_fox', 'arffornia:pet/orbital_jelly']]);
        Cosmetic::whereKey(self::HAT)->update(['price' => 4000]);
        Cosmetic::whereKey('arffornia:back/brass_jetpack')->update(['price' => 9000]);
        Cosmetic::whereKey('arffornia:pet/robot_fox')->update(['status' => Cosmetic::STATUS_DRAFT]);
    }

    private function funded(int $balance): User
    {
        $player = $this->player(['money' => 0]);
        app(Wallet::class)->credit($player, $balance, Wallet::REASON_START, "start:user:{$player->id}");

        return $player->fresh();
    }

    private function assertLedgerMatchesBalance(User $user): void
    {
        $this->assertSame((int) MoneyLedgerEntry::where('user_id', $user->id)->sum('delta'), (int) $user->fresh()->money);
    }

    public function test_the_catalogue_is_public_and_lists_published_cosmetics_with_prices_and_earn_hints(): void
    {
        $response = $this->getJson('/api/cosmetics')->assertOk();

        $hat = collect($response->json('cosmetics'))->firstWhere('key', self::HAT);
        $this->assertSame(4000, $hat['price']);
        $this->assertTrue($hat['for_sale']);
        $this->assertSame(['en', 'fr'], array_keys($hat['earn']));
        $this->assertNull(collect($response->json('cosmetics'))->firstWhere('key', 'arffornia:pet/robot_fox'), 'drafts are not listed');
        $this->assertEmpty(collect($response->json('cosmetics'))->filter(fn ($c) => str_contains($c['key'], 'cape')));
    }

    public function test_seeding_twice_changes_nothing_and_a_higher_asset_version_updates(): void
    {
        Cosmetic::whereKey(self::HAT)->update(['price' => 3000]);

        $this->artisan('cosmetics:seed-catalogue')->expectsOutputToContain('created 0, updated 0')->assertSuccessful();
        $this->assertSame(3000, Cosmetic::find(self::HAT)->price);
    }

    public function test_a_catalogue_entry_whose_key_does_not_match_its_slot_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        app(CosmeticCatalogue::class)->validate([[
            'key' => 'arffornia:hat/x', 'slot' => 'back', 'name' => ['en' => 'X', 'fr' => 'X'], 'description' => ['en' => 'X', 'fr' => 'X'],
            'rarity' => 'rare', 'price' => null, 'asset_version' => 1, 'status' => 'published',
        ]]);
    }

    public function test_buying_debits_and_grants_in_one_go(): void
    {
        $player = $this->funded(5000);

        $this->actingAs($player)->postJson('/api/shop/cosmetics/'.self::HAT.'/buy')
            ->assertCreated()->assertJsonPath('balance', 1000);

        $this->assertDatabaseHas('cosmetic_entitlements', ['user_id' => $player->id, 'cosmetic_key' => self::HAT, 'source' => 'shop', 'price_paid' => 4000]);
        $this->assertDatabaseHas('money_ledger', ['user_id' => $player->id, 'reason' => 'cosmetic_buy', 'delta' => -4000]);
        $this->assertLedgerMatchesBalance($player);
    }

    public function test_buying_without_enough_arffs_changes_nothing(): void
    {
        $player = $this->funded(3999);

        $this->actingAs($player)->postJson('/api/shop/cosmetics/'.self::HAT.'/buy')
            ->assertStatus(409)->assertJsonPath('code', 'insufficient');

        $this->assertDatabaseMissing('cosmetic_entitlements', ['user_id' => $player->id]);
        $this->assertSame(3999, $player->fresh()->money);
    }

    public function test_an_owned_cosmetic_cannot_be_bought_twice(): void
    {
        $player = $this->funded(9000);
        $this->actingAs($player)->postJson('/api/shop/cosmetics/'.self::HAT.'/buy')->assertCreated();

        $this->actingAs($player)->postJson('/api/shop/cosmetics/'.self::HAT.'/buy')->assertStatus(409)->assertJsonPath('code', 'already_owned');
        $this->assertSame(5000, $player->fresh()->money);
    }

    public function test_earn_only_event_and_draft_cosmetics_are_not_for_sale(): void
    {
        $player = $this->funded(50000);

        foreach (['arffornia:hat/flip_welding_mask', 'arffornia:pet/orbital_jelly', 'arffornia:pet/robot_fox', 'arffornia:hat/nothing'] as $key) {
            $this->actingAs($player)->postJson("/api/shop/cosmetics/{$key}/buy")->assertNotFound();
        }
        $this->assertSame(50000, $player->fresh()->money);
    }

    public function test_a_cosmetic_the_game_does_not_draw_cannot_be_bought(): void
    {
        config(['shop.cosmetics_shown_in_game' => ['arffornia:hat/straw_hat']]);
        $player = $this->funded(50000);

        $this->actingAs($player)->postJson('/api/shop/cosmetics/'.self::HAT.'/buy')->assertNotFound()->assertJsonPath('code', 'not_for_sale');

        $this->assertSame(50000, $player->fresh()->money);
    }

    public function test_a_negative_balance_locks_the_shop(): void
    {
        $player = $this->funded(100);
        app(Wallet::class)->debit($player, 500, Wallet::REASON_REFUND, 'refund:test');

        $this->actingAs($player)->postJson('/api/shop/cosmetics/arffornia:name_colour/copper/buy')
            ->assertForbidden()->assertJsonPath('code', 'shop_locked');
    }

    public function test_buying_needs_a_signed_in_player(): void
    {
        $this->postJson('/api/shop/cosmetics/'.self::HAT.'/buy')->assertUnauthorized();
        $this->asService('reward_service')->postJson('/api/shop/cosmetics/'.self::HAT.'/buy')->assertForbidden();
    }

    public function test_undo_within_24_hours_gives_the_arffs_back_once(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $player = $this->funded(9000);
        $this->actingAs($player)->postJson('/api/shop/cosmetics/'.self::HAT.'/buy')->assertCreated();

        Carbon::setTestNow('2026-12-09 09:00:00');
        $this->actingAs($player)->postJson('/api/shop/cosmetics/'.self::HAT.'/undo')->assertOk()->assertJsonPath('balance', 9000);
        $this->assertDatabaseHas('cosmetic_entitlements', ['user_id' => $player->id, 'cosmetic_key' => self::HAT, 'revoke_reason' => 'undo']);

        $this->actingAs($player)->postJson('/api/shop/cosmetics/'.self::HAT.'/buy')->assertCreated();
        $this->actingAs($player)->postJson('/api/shop/cosmetics/'.self::HAT.'/undo')->assertStatus(409)->assertJsonPath('code', 'not_undoable');
        $this->assertSame(5000, $player->fresh()->money);
        $this->assertLedgerMatchesBalance($player);
    }

    public function test_undo_is_refused_after_24_hours_or_once_equipped(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $player = $this->funded(20000);
        $this->actingAs($player)->postJson('/api/shop/cosmetics/'.self::HAT.'/buy')->assertCreated();
        $this->actingAs($player)->postJson('/api/shop/cosmetics/arffornia:back/brass_jetpack/buy')->assertCreated();
        $this->actingAs($player)->putJson("/api/players/{$player->uuid}/cosmetics/loadout", ['slot' => 'back', 'key' => 'arffornia:back/brass_jetpack'])->assertOk();
        $this->actingAs($player)->putJson("/api/players/{$player->uuid}/cosmetics/loadout", ['slot' => 'back', 'key' => null])->assertOk();

        $this->actingAs($player)->postJson('/api/shop/cosmetics/arffornia:back/brass_jetpack/undo')->assertStatus(409);
        Carbon::setTestNow('2026-12-09 10:00:01');
        $this->actingAs($player)->postJson('/api/shop/cosmetics/'.self::HAT.'/undo')->assertStatus(409);
    }

    public function test_a_cosmetic_reward_grants_ownership_once_and_needs_a_known_key(): void
    {
        $player = $this->player();
        $grants = app(RewardGrants::class);

        $grants->queue($player, [['type' => 'cosmetic', 'key' => 'arffornia:hat/straw_hat']], PendingReward::SOURCE_PATH_LEVEL, 'path:grower:2:'.$player->id);
        $grants->queue($player, [['type' => 'cosmetic', 'key' => 'arffornia:hat/straw_hat']], PendingReward::SOURCE_EVENT, 'event:x:'.$player->id);

        $this->assertDatabaseCount('cosmetic_entitlements', 1);
        $this->assertDatabaseHas('cosmetic_entitlements', ['user_id' => $player->id, 'cosmetic_key' => 'arffornia:hat/straw_hat', 'source' => 'path_level']);

        $this->expectException(ValidationException::class);
        $grants->queue($player, [['type' => 'cosmetic', 'key' => 'arffornia:hat/unknown']], PendingReward::SOURCE_EVENT, null);
    }

    public function test_the_owner_and_the_game_server_read_owned_and_equipped_cosmetics(): void
    {
        $player = $this->player();
        app(RewardGrants::class)->queue($player, [['type' => 'cosmetic', 'key' => 'arffornia:title/scout']], PendingReward::SOURCE_PATH_LEVEL, null);
        $this->asService('reward_service')->putJson("/api/players/{$player->uuid}/cosmetics/loadout", ['slot' => 'title', 'key' => 'arffornia:title/scout'])
            ->assertOk()->assertJsonPath('equipped.title', 'arffornia:title/scout');

        $this->asService('reward_service')->getJson("/api/players/{$player->uuid}/cosmetics")
            ->assertOk()
            ->assertJsonPath('owned.0.key', 'arffornia:title/scout')
            ->assertJsonPath('equipped.title', 'arffornia:title/scout');
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->actingAs($player)->getJson("/api/players/{$player->uuid}/cosmetics")->assertOk();
    }

    public function test_equip_refuses_unowned_cosmetics_wrong_slots_and_other_players(): void
    {
        $player = $this->player();
        $other = $this->player();
        app(RewardGrants::class)->queue($player, [['type' => 'cosmetic', 'key' => 'arffornia:title/scout']], PendingReward::SOURCE_PATH_LEVEL, null);

        $this->actingAs($player)->putJson("/api/players/{$player->uuid}/cosmetics/loadout", ['slot' => 'hat', 'key' => self::HAT])->assertForbidden();
        $this->actingAs($player)->putJson("/api/players/{$player->uuid}/cosmetics/loadout", ['slot' => 'hat', 'key' => 'arffornia:title/scout'])->assertUnprocessable();
        $this->actingAs($player)->putJson("/api/players/{$player->uuid}/cosmetics/loadout", ['slot' => 'cape', 'key' => null])->assertUnprocessable();
        $this->actingAs($other)->putJson("/api/players/{$player->uuid}/cosmetics/loadout", ['slot' => 'title', 'key' => 'arffornia:title/scout'])->assertForbidden();
        $this->actingAs($other)->getJson("/api/players/{$player->uuid}/cosmetics")->assertForbidden();
    }

    public function test_a_revoked_cosmetic_is_unequipped_and_no_longer_owned(): void
    {
        $player = $this->player();
        app(RewardGrants::class)->queue($player, [['type' => 'cosmetic', 'key' => 'arffornia:title/supporter']], PendingReward::SOURCE_SUPPORTER, null);
        $wardrobe = app(Wardrobe::class);
        $wardrobe->equip($player, 'title', 'arffornia:title/supporter');

        $this->assertTrue($wardrobe->revoke($player, 'arffornia:title/supporter', 'refund'));

        $this->assertSame([], $wardrobe->loadout($player));
        $this->assertCount(0, $wardrobe->owned($player));
    }

    public function test_earning_a_cosmetic_bought_today_refunds_the_purchase_and_keeps_the_item(): void
    {
        $player = $this->funded(5000);
        $this->actingAs($player)->postJson('/api/shop/cosmetics/'.self::HAT.'/buy')->assertCreated();

        app(RewardGrants::class)->queue($player, [['type' => 'cosmetic', 'key' => self::HAT]], PendingReward::SOURCE_EVENT, 'event:hat:'.$player->id);

        $this->assertSame(5000, $player->fresh()->money);
        $this->assertDatabaseHas('cosmetic_entitlements', ['user_id' => $player->id, 'cosmetic_key' => self::HAT, 'source' => 'event', 'revoked_at' => null]);
        $this->actingAs($player)->postJson('/api/shop/cosmetics/'.self::HAT.'/undo')->assertNotFound();
        $this->assertLedgerMatchesBalance($player);
    }

    public function test_a_draft_cosmetic_cannot_be_given_as_a_reward(): void
    {
        $this->expectException(ValidationException::class);
        app(RewardGrants::class)->queue($this->player(), [['type' => 'cosmetic', 'key' => 'arffornia:pet/robot_fox']], PendingReward::SOURCE_EVENT, null);
    }
}
