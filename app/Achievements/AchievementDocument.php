<?php

namespace App\Achievements;

use Carbon\CarbonImmutable;

/**
 * Read access to one catalogue document. An achievement without `levels` is one badge at level 1.
 *
 * @phpstan-type Level array{level: int, tier: string, target: int, announce: string, rewards: list<array<string, mixed>>}
 */
final readonly class AchievementDocument
{
    public const TIERS = ['bronze', 'silver', 'gold', 'diamond'];

    public function __construct(public array $data)
    {
    }

    public function id(): string
    {
        return $this->data['id'];
    }

    public function category(): string
    {
        return $this->data['category'];
    }

    public function source(): string
    {
        return $this->data['source'];
    }

    public function visibility(): string
    {
        return $this->data['visibility'] ?? 'visible';
    }

    public function scope(): string
    {
        return $this->data['scope'] ?? 'player';
    }

    public function trigger(): ?string
    {
        return $this->data['criteria']['trigger'] ?? null;
    }

    public function criteria(): array
    {
        return $this->data['criteria'] ?? [];
    }

    public function isCounter(): bool
    {
        $count = $this->data['criteria']['count'] ?? false;

        return $count === true || is_string($count);
    }

    /** @return list<Level> */
    public function levels(): array
    {
        $announce = $this->data['announce'] ?? 'team';
        if (! isset($this->data['levels'])) {
            return [[
                'level' => 1,
                'tier' => $this->data['tier'],
                'target' => (int) ($this->data['target'] ?? 1),
                'announce' => $announce,
                'rewards' => $this->data['rewards'] ?? [],
            ]];
        }

        $levels = array_map(fn (array $level) => [
            'level' => (int) $level['level'],
            'tier' => $level['tier'],
            'target' => (int) $level['target'],
            'announce' => $level['announce'] ?? $announce,
            'rewards' => $level['rewards'] ?? [],
        ], $this->data['levels']);
        usort($levels, fn (array $a, array $b) => $a['level'] <=> $b['level']);

        return $levels;
    }

    /** @return Level|null */
    public function level(int $level): ?array
    {
        foreach ($this->levels() as $entry) {
            if ($entry['level'] === $level) {
                return $entry;
            }
        }

        return null;
    }

    public function hasLevels(): bool
    {
        return isset($this->data['levels']) && count($this->data['levels']) > 1;
    }

    public function text(string $field, ?string $locale = null): ?string
    {
        $text = $this->data[$field] ?? null;
        if (! is_array($text)) {
            return null;
        }
        $locale ??= app()->getLocale();

        return $text[$locale] ?? $text['en'] ?? $text['fr'] ?? null;
    }

    /** The name, with the roman numeral of the level when the achievement is a series. */
    public function name(?string $locale = null, ?int $level = null): string
    {
        $name = (string) $this->text('name', $locale);

        return $level !== null && $this->hasLevels() ? $name . ' ' . self::roman($level) : $name;
    }

    public function description(?string $locale = null, ?int $level = null): string
    {
        $levels = $this->levels();
        $target = ($level === null ? null : $this->level($level)) ?? $levels[0];

        return str_replace('%target%', number_format($target['target'], 0, __('common.number.decimal', [], $locale), __('common.number.thousands', [], $locale)), (string) $this->text('description', $locale));
    }

    public function iconItem(): ?string
    {
        return $this->data['icon']['item'] ?? null;
    }

    public function iconUrl(int $size = 128): string
    {
        if (isset($this->data['icon']['image'])) {
            return asset($this->data['icon']['image']);
        }
        $item = $this->iconItem() ?? 'minecraft:barrier';

        return url('/icons/' . $size . '/' . implode('/', array_map('rawurlencode', explode('/', str_replace(':', '/', $item)))) . '.png');
    }

    /** @return array{from: CarbonImmutable, until: CarbonImmutable}|null */
    public function window(): ?array
    {
        $available = $this->data['available'] ?? null;
        if (! is_array($available)) {
            return null;
        }

        return ['from' => CarbonImmutable::parse($available['from']), 'until' => CarbonImmutable::parse($available['until'])];
    }

    public static function roman(int $number): string
    {
        return [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X'][$number] ?? (string) $number;
    }
}
