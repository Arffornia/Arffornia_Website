<?php

namespace Tests\Feature;

use App\Models\Cosmetic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShopPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('cosmetics:seed-catalogue')->assertSuccessful();
    }

    private function shop(string $locale = 'en'): TestResponse
    {
        return $this->withUnencryptedCookie('locale', $locale)->get('/shop')->assertOk();
    }

    public function test_every_family_is_shown_with_its_price_and_the_play_time_behind_it(): void
    {
        $this->shop()
            ->assertSeeInOrder(['Hats and gear', 'Station Hard Hat', '600 coins', 'about 8 hours of quests'])
            ->assertSeeInOrder(['Pets', 'Ember, the robot fox', '1,500 coins', 'about 20 hours of quests'])
            ->assertSee(['Trails', 'Titles and name colours', 'rocket', 'Your machines']);
    }

    public function test_every_priced_cosmetic_is_on_the_page(): void
    {
        $page = $this->shop();

        $priced = Cosmetic::published()->whereNotNull('price')->pluck('key');
        $this->assertGreaterThan(10, $priced->count());
        foreach ($priced as $key) {
            $page->assertSee('data-cosmetic="'.substr($key, strlen('arffornia:')).'"', false);
        }
    }

    public function test_nothing_the_game_does_not_draw_is_for_sale(): void
    {
        $this->assertSame([], config('shop.cosmetics_shown_in_game'));
        $this->assertCount(0, Cosmetic::all()->filter->isForSale());

        $this->shop()->assertSee('Coming soon')->assertDontSee('id="buy-button"', false);
    }

    public function test_once_the_game_draws_one_hat_only_that_hat_is_for_sale(): void
    {
        config(['shop.cosmetics_shown_in_game' => ['arffornia:hat/hard_hat']]);

        $page = $this->shop()->assertSee('Not all on sale yet')->assertDontSee('The game does not show these items yet');

        $this->assertSame(['arffornia:hat/hard_hat'], Cosmetic::all()->filter->isForSale()->pluck('key')->all());
        $cards = explode('data-cosmetic="', (string) $page->getContent());
        $onSale = array_values(array_filter(array_slice($cards, 1), fn (string $card) => ! str_contains(strstr($card, '</article>', true), 'Coming soon')));
        $this->assertCount(1, $onSale);
        $this->assertStringStartsWith('hat/hard_hat"', $onSale[0]);
    }

    public function test_only_a_finished_model_has_a_picture(): void
    {
        $page = $this->shop();

        $page->assertSee('images/cosmetics/hard_hat.webp', false)->assertSee('images/cosmetics/robot_fox.webp', false);
        $page->assertDontSee('images/cosmetics/brass_jetpack.webp', false)->assertSee('Picture to come');
    }

    /** @return array<string, array{string, string, string}> */
    public static function realMoney(): array
    {
        return [
            'en' => ['en', 'Today nothing here can be bought with real money.', 'All the money it receives goes back into the project.'],
            'fr' => ['fr', 'Aujourd’hui, rien ne s’achète ici avec de l’argent réel.', 'Tout l’argent reçu repart dans le projet.'],
        ];
    }

    #[DataProvider('realMoney')]
    public function test_the_page_says_what_real_money_does(string $locale, string $today, string $use): void
    {
        $this->shop($locale)->assertSee([$today, $use]);
    }

    public function test_the_page_does_not_deny_real_purchases_once_they_are_open(): void
    {
        config(['payments.enabled' => true, 'services.stripe.secret' => 'rk_test_only_not_a_real_key']);

        $this->shop()->assertDontSee('Today nothing here can be bought with real money.')->assertSee('You can also buy some');
    }

    public function test_the_page_does_not_offer_real_purchases_while_the_payment_key_is_missing(): void
    {
        config(['payments.enabled' => true, 'services.stripe.secret' => '']);

        $this->shop()->assertSee('Today nothing here can be bought with real money.');
    }

    public function test_the_shipped_money_report_is_empty_and_hidden(): void
    {
        $report = config('shop.money_report');

        $this->assertSame([null, null], [$report['month'], $report['received']], 'only the owner fills these in');
        $this->assertSame([], array_filter($report['costs'], fn ($amount) => $amount !== null));
        $this->shop()->assertDontSee('data-shop-money-report', false);
    }

    public function test_the_money_report_shows_only_the_lines_the_owner_filled(): void
    {
        config(['shop.money_report' => ['month' => '2027-01', 'costs' => ['servers' => null, 'electricity' => 12.5, 'domain' => null, 'tools' => null], 'received' => 0]]);

        $this->shop('fr')->assertSeeInOrder(['Les chiffres de janvier 2027', 'Électricité', '12,50 €', 'Reçu des joueurs', '0,00 €'])->assertDontSee('Nom de domaine');
    }
}
