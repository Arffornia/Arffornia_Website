<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VotePageRewardTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = ['type' => 'key', 'crate' => 'arffornia:vote', 'count' => 1];

    /** @return array<string, array{string, list<array<string, mixed>>|null, string, string}> */
    public static function rewards(): array
    {
        return [
            'the shipped diamond, in English' => ['en', null, 'reward in game: 1 × Diamond.', 'key'],
            'the shipped diamond, in French' => ['fr', null, 'récompense en jeu : 1 × Diamant.', 'clé'],
            'a key once it is configured' => ['en', [self::KEY], 'reward in game: 1 × Vote crate key.', 'Diamond'],
        ];
    }

    /** @param list<array<string, mixed>>|null $configured */
    #[DataProvider('rewards')]
    public function test_the_open_vote_page_promises_the_reward_a_vote_gives(string $locale, ?array $configured, string $promise, string $absent): void
    {
        config(['site.private_beta' => false]);
        if ($configured !== null) {
            config(['rewards.vote' => $configured]);
        }

        $page = $this->withUnencryptedCookie('locale', $locale)->get('/vote');

        $this->assertSame(1, preg_match('/<h1 class="ui-h1">.*?<p>(.*?)<\/p>/s', (string) $page->getContent(), $matches));
        $lead = str_replace("\u{a0}", ' ', html_entity_decode($matches[1]));
        $this->assertStringContainsString($promise, $lead);
        $this->assertStringNotContainsString($absent, $lead);
    }
}
