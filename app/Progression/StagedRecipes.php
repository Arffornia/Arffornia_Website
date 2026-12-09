<?php

namespace App\Progression;

use App\Services\RecipeDatapackService;

/**
 * The mod's milestone lock (`arffornia:staged`, Arffornia_Mods recipe/staged): a wrapper written at an original
 * recipe's id, with a `gate`, an optional `title` {en, fr} and the original crafting recipe as `recipe`. The gate and
 * title are derived from the owning milestone wherever the site writes the body, so a renamed key never leaves a
 * stale gate.
 */
final class StagedRecipes
{
    public const TYPE = 'arffornia:staged';

    private const BODY_KEYS = ['type', 'gate', 'title', 'recipe'];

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
        $type = is_array($inner) ? ($inner['type'] ?? null) : null;
        if (! is_string($type) || ! RecipeDatapackService::isResourceId($type)) {
            return 'recipe is not a recipe with a type';
        }
        if ($type === self::TYPE) {
            return 'recipe is itself a staged recipe';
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
}
