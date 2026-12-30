<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;

/**
 * A catalogue entry (spec 027). `name`, `description` and `earn` are `{en, fr}`. Retired cosmetics stay owned and
 * wearable; only published ones are listed and sold.
 *
 * @property string $key
 * @property string $slot
 * @property array{en: string, fr: string} $name
 * @property array{en: string, fr: string} $description
 * @property array{en: string, fr: string}|null $earn
 * @property string $rarity
 * @property int|null $price
 * @property string|null $species
 * @property bool $supporter_style
 * @property bool $event_only
 * @property Carbon|null $available_from
 * @property Carbon|null $available_until
 * @property int $asset_version
 * @property string $status
 */
class Cosmetic extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_RETIRED = 'retired';

    /** Statuses a reward may give; a draft is not given. */
    public const GIVABLE = [self::STATUS_PUBLISHED, self::STATUS_RETIRED];

    /** Player slots (one item each); the team slots are not in a player's loadout. */
    public const PLAYER_SLOTS = ['title', 'name_colour', 'hat', 'back', 'outfit', 'trail', 'pet', 'emoji_pack', 'emote'];

    public const TEAM_SLOTS = ['capsule_livery', 'banner', 'rocket_livery', 'machine_finish'];

    public const RARITIES = ['common', 'rare', 'epic', 'legendary'];

    public const KEY_PATTERN = '/^arffornia:[a-z_]+\/[a-z0-9_]{1,64}$/';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'name' => 'array',
        'description' => 'array',
        'earn' => 'array',
        'price' => 'integer',
        'supporter_style' => 'boolean',
        'event_only' => 'boolean',
        'available_from' => 'datetime',
        'available_until' => 'datetime',
        'asset_version' => 'integer',
    ];

    /** @param Builder<Cosmetic> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', self::STATUS_PUBLISHED);
    }

    /**
     * The keys a player cannot be given: unknown to the catalogue table, or still a draft.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public static function notGivable(array $keys): array
    {
        return array_values(array_diff($keys, self::whereIn('key', $keys)->whereIn('status', self::GIVABLE)->pluck('key')->all()));
    }

    /**
     * Whether the game draws every one of these cosmetics. An unknown key is not drawn.
     *
     * @param  list<string>  $keys
     */
    public static function areAllDrawnInGame(array $keys): bool
    {
        $keys = array_unique($keys);

        return self::whereIn('key', $keys)->whereIn('key', config('shop.cosmetics_shown_in_game'))->count() === count($keys);
    }

    public function isDrawnInGame(): bool
    {
        return in_array($this->key, config('shop.cosmetics_shown_in_game'), true);
    }

    /** The key without its namespace and slot. */
    public function shortId(): string
    {
        return substr($this->key, strrpos($this->key, '/') + 1);
    }

    public function localizedName(): string
    {
        return $this->name[App::getLocale() === 'fr' ? 'fr' : 'en'];
    }

    public function localizedDescription(): string
    {
        return $this->description[App::getLocale() === 'fr' ? 'fr' : 'en'];
    }

    /** Only a finished model has a picture. */
    public function pictureUrl(): ?string
    {
        $image = "images/cosmetics/{$this->shortId()}.webp";

        return is_file(public_path($image)) ? asset($image) : null;
    }

    /** Sold for Arffs now: published, priced, drawn by the game, not event-only, inside its window. */
    public function isForSale(): bool
    {
        return $this->status === self::STATUS_PUBLISHED
            && $this->price !== null
            && $this->isDrawnInGame()
            && ! $this->event_only
            && ($this->available_from === null || $this->available_from->isPast())
            && ($this->available_until === null || $this->available_until->isFuture());
    }
}
