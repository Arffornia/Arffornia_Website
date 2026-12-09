<?php

namespace App\Progression;

use App\Services\RecipeDatapackService;
use stdClass;

/**
 * The mod's milestone lock (`arffornia:staged`, Arffornia_Mods recipe/staged): a wrapper written at an original
 * recipe's id, with a `gate`, an optional `title` {en, fr} and the original crafting recipe as `recipe`. The gate and
 * title are derived from the owning milestone wherever the site writes the body, so a renamed key never leaves a
 * stale gate.
 *
 * The inner recipe is kept as decoded JSON objects (stdClass), never PHP arrays: an empty `{}` or a `{"0": ...}`
 * key map would come back as a JSON list, which the game's codec refuses, and the original would then be gone.
 */
final class StagedRecipes
{
    public const TYPE = 'arffornia:staged';

    private const BODY_KEYS = ['type', 'gate', 'title', 'recipe'];

    /**
     * Vanilla serializers whose recipes are not crafting recipes, which the mod's codec refuses to wrap. Mods' crafting
     * serializers are too many to list (kubejs, pneumaticcraft, computercraft...): the generator keeps only recipes of
     * recipe type `minecraft:crafting`, so any other serializer is trusted.
     */
    private const NOT_CRAFTING_TYPES = [
        'minecraft:blasting',
        'minecraft:campfire_cooking',
        'minecraft:smelting',
        'minecraft:smithing_transform',
        'minecraft:smithing_trim',
        'minecraft:smoking',
        'minecraft:stonecutting',
    ];

    /** Why the wrapper cannot be used, or null. `$gate` null skips the gate check (the caller rewrites it). */
    public static function problem(mixed $id, mixed $body, ?string $gate): ?string
    {
        if (! is_string($id) || ! RecipeDatapackService::isResourceId($id)) {
            return 'id is not a resource id';
        }
        if (! is_array($body) || ($body['type'] ?? null) !== self::TYPE) {
            return 'body type is not '.self::TYPE;
        }
        if (array_diff(array_keys($body), self::BODY_KEYS) !== []) {
            return 'body has keys other than '.implode(', ', self::BODY_KEYS);
        }
        if ($gate !== null && ($body['gate'] ?? null) !== $gate) {
            return "gate is not the owning milestone's ({$gate})";
        }
        if (isset($body['title']) && (! is_array($body['title']) || ! is_string($body['title']['en'] ?? null))) {
            return 'title is not {en, fr}';
        }
        $inner = $body['recipe'] ?? null;
        $type = match (true) {
            $inner instanceof stdClass => $inner->type ?? null,
            is_array($inner) => $inner['type'] ?? null,
            default => null,
        };
        if (! is_string($type) || ! RecipeDatapackService::isResourceId($type)) {
            return 'recipe is not a recipe with a type';
        }
        if ($type === self::TYPE) {
            return 'recipe is itself a staged recipe';
        }
        if (in_array($type, self::NOT_CRAFTING_TYPES, true)) {
            return "recipe type {$type} is not a crafting recipe the lock can wrap";
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $stored  a body that passed problem()
     * @param  array{en: string, fr?: string}  $title
     * @return array<string, mixed>
     */
    public static function body(array $stored, string $milestoneKey, array $title): array
    {
        return [
            'type' => self::TYPE,
            'gate' => RecipeDatapackService::milestoneStage($milestoneKey),
            'title' => $title,
            'recipe' => $stored['recipe'],
        ];
    }

    /**
     * json_decode(..., true), except that the inner recipe of every staged body keeps its JSON objects.
     *
     * @throws \JsonException
     */
    public static function decode(string $json): mixed
    {
        return self::arrays(json_decode($json, false, 512, JSON_THROW_ON_ERROR));
    }

    private static function arrays(mixed $node): mixed
    {
        if (is_array($node)) {
            return array_map(self::arrays(...), $node);
        }
        if (! $node instanceof stdClass) {
            return $node;
        }
        $staged = ($node->type ?? null) === self::TYPE;
        $result = [];
        foreach (get_object_vars($node) as $key => $value) {
            $result[$key] = $staged && $key === 'recipe' ? $value : self::arrays($value);
        }

        return $result;
    }
}
