<?php

namespace App\Content;

use App\Achievements\AchievementDocument;
use App\Models\Cosmetic;
use App\Models\PathQuest;
use App\Models\ShopItem;
use Illuminate\Support\Facades\File;

/**
 * What the site keeps out of sight because nobody can do or get it in the pack it is configured for (`site.pack`), nor
 * while votes or payments are closed. The one place that decides: pages, the launcher and the mod all read through it.
 * Entries are in `resources/content/pack-visibility.json`, proved by `content:check` (PackVisibilityLint).
 */
final class PackVisibility
{
    /** The mods the guide names in a sentence of their own ("With Oritech, ..."), without a link to one of their items. */
    public const MODS_NAMED_IN_GUIDE = [
        'Create' => 'create',
        'Mekanism' => 'mekanism',
        'PneumaticCraft' => 'pneumaticcraft',
        'Oritech' => 'oritech',
        'Just Dire Things' => 'justdirethings',
        'Industrial Foregoing' => 'industrialforegoing',
        'Mystical Agriculture' => 'mysticalagriculture',
    ];

    /** @param array<string, array{mods: list<string>|null, hidden: array<string, array<string, string>>}> $packs */
    public function __construct(private readonly array $packs) {}

    public static function ofShippedPacks(): self
    {
        return new self(File::json(resource_path('content/pack-visibility.json'), JSON_THROW_ON_ERROR)['packs']);
    }

    /** @return array<string, array{mods: list<string>|null, hidden: array<string, array<string, string>>}> */
    public function packs(): array
    {
        return $this->packs;
    }

    public function hides(string $kind, string $key): bool
    {
        return isset($this->pack()['hidden'][$kind][$key]);
    }

    /** @return list<string> */
    public function hidden(string $kind): array
    {
        return array_keys($this->pack()['hidden'][$kind] ?? []);
    }

    /** Whether the mod of a namespaced id (item, block, entity, advancement) is in the pack. */
    public function hasMod(string $id): bool
    {
        return self::isOf($id, $this->pack()['mods'] ?? null);
    }

    public function showsQuest(PathQuest $quest): bool
    {
        return ! $this->hides('quests', $quest->key) && self::usesOnly($quest->document['criteria'], $this->pack()['mods'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $criteria
     * @param  list<string>|null  $mods  null for every mod
     */
    public static function usesOnly(array $criteria, ?array $mods): bool
    {
        foreach (['item', 'block', 'multiblock', 'entity', 'advancement'] as $field) {
            if (is_string($criteria[$field] ?? null) && ! self::isOf($criteria[$field], $mods)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The achievement without the levels nobody can reach, null when none is left. Levels up to `$held` were won and stay.
     */
    public function achievement(AchievementDocument $doc, int $held = 0): ?AchievementDocument
    {
        $isClosed = $this->hidesAchievement($doc);
        $levels = array_values(array_filter($doc->levels(), fn (array $level) => $level['level'] <= $held
            || ! $isClosed && ! $this->hides('achievements', $doc->id().'#'.$level['level'])));
        if ($levels === []) {
            return null;
        }

        return count($levels) === count($doc->levels()) ? $doc : new AchievementDocument([...$doc->data, 'levels' => $levels]);
    }

    public function hidesAchievement(AchievementDocument $doc): bool
    {
        return $this->hides('achievements', $doc->id())
            || $doc->trigger() === 'vote_cast' && config('site.private_beta')
            || ! self::usesOnly($doc->criteria(), $this->pack()['mods'] ?? null);
    }

    public function showsCosmetic(Cosmetic $cosmetic): bool
    {
        return ! $this->hides('cosmetics', $cosmetic->key) && (! $cosmetic->supporter_style || config('payments.enabled'));
    }

    /** Also false for a look the game does not draw: a buyer would not see it (config `shop.cosmetic_slots_shown_in_game`). */
    public function showsShopItem(ShopItem $item): bool
    {
        $cosmetics = [];
        foreach ($item->contents ?? [] as $entry) {
            if (is_string($entry['item'] ?? null) && ! $this->hasMod($entry['item'])) {
                return false;
            }
            // The nodes of a cosmetics mod the pack does not have.
            if (is_string($entry['node'] ?? null) && str_starts_with($entry['node'], 'cosmetic.')) {
                return false;
            }
            if (($entry['type'] ?? null) === 'cosmetic') {
                $cosmetics[] = (string) ($entry['key'] ?? '');
            }
        }

        return $cosmetics === [] || Cosmetic::areAllDrawnInGame($cosmetics);
    }

    /** @param list<string>|null $mods */
    private static function isOf(string $id, ?array $mods): bool
    {
        return $mods === null || in_array(explode(':', $id, 2)[0], $mods, true);
    }

    /** Guide text without the sentences that need a mod the pack does not have: by a link to its item, or "With Oritech, ...". */
    public function guideText(string $markdown): string
    {
        return (string) preg_replace_callback('/^.*(?:<ItemLink |\b(?:With|Avec) ).*$/m', function (array $line): string {
            $sentences = preg_split('/(?<=\.)\s+(?=\p{Lu})/u', $line[0]) ?: [];

            return implode(' ', array_filter($sentences, function (string $sentence): bool {
                preg_match_all('/<ItemLink id="([^"]+)"/', $sentence, $links);

                $needed = [...$links[1], ...self::modsNamedAtTheStartOf($sentence)];

                return array_filter($needed, fn (string $id) => ! $this->hasMod($id)) === [];
            }));
        }, $markdown);
    }

    /** @return list<string> */
    private static function modsNamedAtTheStartOf(string $sentence): array
    {
        if (preg_match('/^(?:With|Avec) ([^,]+),/', $sentence, $start) !== 1) {
            return [];
        }

        return array_values(array_filter(self::MODS_NAMED_IN_GUIDE, fn (string $name) => str_contains($start[1], $name), ARRAY_FILTER_USE_KEY));
    }

    /** Changes with everything above, so the mod reads a catalogue again after a change of pack or setting (0 to 999). */
    public function fingerprint(): int
    {
        return crc32(json_encode([$this->pack(), (bool) config('site.private_beta')], JSON_THROW_ON_ERROR)) % 1000;
    }

    /** @return array{mods?: list<string>|null, hidden?: array<string, array<string, string>>} an unknown pack hides nothing */
    private function pack(): array
    {
        return $this->packs[(string) config('site.pack')] ?? [];
    }
}
