<?php

namespace App\Services;

use App\Models\Milestone;
use App\Models\MilestoneUnlock;
use App\Models\Recipe;
use App\Models\StagedRecipe;
use App\Progression\Keys;
use App\Progression\ModelSerializer;
use App\Progression\StagedRecipes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use ZipArchive;

/**
 * Builds the recipe datapack the mod downloads (Arffornia_Mods#14):
 * - each wrapped keystone original as the mod's `arffornia:staged` lock at the original's own id, gated by
 *   `arffornia:milestone/<key>` and titled from the owning milestone as they are now;
 * - each banned recipe disabled with a `neoforge:false` condition, except at a wrapped id, where the lock replaces it,
 *   and except the bans of an unlock whose replacement was a retired Crafter recipe, so the original still crafts;
 * - machine recipes as `arffornia:machine` recipes for the machine they name. The Crafter is retired (owner decision
 *   2026-12-09): a recipe with no machine or `arffornia:crafter` is not published.
 * No advancements: milestones complete in the Space Elevator only (docs ADR 0017).
 * Identical data gives identical bytes, so the sha256 is a stable version and ETag.
 */
class RecipeDatapackService
{
    public const PACK_FORMAT = 48;

    public const RETIRED_CRAFTER = 'arffornia:crafter';

    private const NAMESPACE = '[a-z0-9_.-]+';

    private const PATH_SEGMENT = '[a-z0-9_.-]+';

    private const MAX_STACK = 99;

    private const FIXED_MTIME = 315532800;

    public static function milestoneStage(string $milestoneKey): string
    {
        return 'arffornia:milestone/'.$milestoneKey;
    }

    /** The mod reads an all-digit `milestone/<n>` as a legacy row id, so such a key would gate on the wrong milestone. */
    public static function isGateKey(?string $milestoneKey): bool
    {
        return $milestoneKey !== null && preg_match(Keys::MILESTONE_PATTERN, $milestoneKey) === 1 && ! ctype_digit($milestoneKey);
    }

    /** @return array<string, array<mixed>> pack path => JSON body, sorted by path */
    public function files(): array
    {
        $files = [];

        $wrapped = $this->stagedFiles();
        // A ban whose only replacement was a retired Crafter recipe would leave the item with no recipe at all.
        $bans = MilestoneUnlock::query()
            ->whereDoesntHave('recipe', fn ($recipe) => $recipe->where(fn ($machine) => $machine->whereNull('machine')->orWhere('machine', self::RETIRED_CRAFTER)))
            ->pluck('recipes_to_ban')->flatten()->filter()->unique();
        foreach ($bans as $recipeId) {
            $path = $this->recipePath((string) $recipeId);
            if ($path !== null && ! isset($wrapped[$path])) {
                $files[$path] = ['neoforge:conditions' => [['type' => 'neoforge:false']]];
            }
        }

        $recipes = Recipe::with('milestoneUnlock.milestone:id,key')->orderBy('id')->get();
        foreach ($recipes as $recipe) {
            if ($recipe->machine === null || $recipe->machine === self::RETIRED_CRAFTER) {
                continue;
            }
            $path = $this->recipePath($recipe->type);
            $body = $path !== null && ! isset($wrapped[$path]) ? $this->machineRecipe($recipe) : null;
            if ($body === null) {
                Log::warning('Recipe datapack: skipping unusable recipe', ['id' => $recipe->id, 'type' => $recipe->type]);

                continue;
            }
            $files[$path] = $body;
        }

        $files = $wrapped + $files;
        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * The zip and its sha256, cached until a recipe, a wrapper, an unlock or a milestone key or title changes. The
     * short TTL bounds two edits landing in the same second, which the key cannot tell apart.
     *
     * @return array{0: string, 1: string}
     */
    public function current(): array
    {
        $key = 'recipe-datapack:'.sha1(json_encode([
            Recipe::count(), Recipe::max('updated_at'), Recipe::max('id'),
            MilestoneUnlock::count(), MilestoneUnlock::max('updated_at'), MilestoneUnlock::max('id'),
            StagedRecipe::count(), StagedRecipe::max('updated_at'), StagedRecipe::max('id'),
            Milestone::orderBy('id')->get(['id', 'key', 'name', 'name_fr'])->toArray(),
        ]));

        return Cache::remember($key, now()->addMinutes(5), function () {
            $zip = $this->build();

            return [$zip, hash('sha256', $zip)];
        });
    }

    /** @return array<string, array<mixed>> pack path => staged body; the first row wins an id wrapped twice */
    private function stagedFiles(): array
    {
        $files = [];
        $rows = StagedRecipe::with('milestoneUnlock:id,milestone_id,gate_mode', 'milestoneUnlock.milestone:id,key,name,name_fr')->orderBy('id')->get();
        foreach ($rows as $staged) {
            $milestone = $staged->milestoneUnlock?->milestone;
            $path = $this->recipePath($staged->recipe_id);
            $problem = match (true) {
                $milestone === null || ! self::isGateKey($milestone->key) => 'no milestone key the mod can gate on',
                ($staged->milestoneUnlock->gate_mode ?? 'crafting') !== 'crafting' => 'its unlock is not in crafting gate mode',
                $path === null => 'id is not a resource id',
                isset($files[$path]) => 'id is already wrapped',
                default => StagedRecipes::problem($staged->recipe_id, $staged->body, null),
            };
            if ($problem !== null) {
                Log::warning('Recipe datapack: skipping unusable staged recipe', ['id' => $staged->id, 'recipe' => $staged->recipe_id, 'reason' => $problem]);

                continue;
            }
            $files[$path] = StagedRecipes::body($staged->body, $milestone->key, ModelSerializer::text($milestone->name, $milestone->name_fr));
        }

        return $files;
    }

    /** @return string the zip bytes */
    public function build(): string
    {
        $entries = ['pack.mcmeta' => ['pack' => ['pack_format' => self::PACK_FORMAT, 'description' => 'Arffornia progression recipes']]]
            + $this->files();

        $tmp = tempnam(sys_get_temp_dir(), 'arffornia-datapack');
        $zip = new ZipArchive;
        if ($tmp === false || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create the datapack archive');
        }
        try {
            foreach ($entries as $name => $body) {
                $zip->addFromString($name, json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
                $zip->setMtimeName($name, self::FIXED_MTIME);
                $zip->setCompressionName($name, ZipArchive::CM_DEFLATE);
            }
            if (! $zip->close()) {
                throw new RuntimeException('Cannot write the datapack archive');
            }

            return (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    /** A `namespace:path` id the mod accepts: no `..` anywhere, no empty or `.` segment. */
    public static function isResourceId(string $id): bool
    {
        $pattern = '/^'.self::NAMESPACE.':'.self::PATH_SEGMENT.'(\\/'.self::PATH_SEGMENT.')*$/';
        if (! preg_match($pattern, $id) || str_contains($id, '..')) {
            return false;
        }
        [$namespace, $path] = explode(':', $id, 2);

        return $namespace !== '.' && ! in_array('.', explode('/', $path), true);
    }

    private function recipePath(string $recipeId): ?string
    {
        if (! self::isResourceId($recipeId)) {
            return null;
        }
        [$namespace, $path] = explode(':', $recipeId, 2);

        return "data/{$namespace}/recipe/{$path}.json";
    }

    /** @return array<string, mixed>|null */
    private function machineRecipe(Recipe $recipe): ?array
    {
        $ingredients = [];
        foreach ($recipe->ingredients ?? [] as $ingredient) {
            if ($ingredient === null) {
                continue;
            }
            $key = is_array($ingredient) && ! empty($ingredient['tag']) ? 'tag' : 'item';
            $value = is_array($ingredient) ? ($ingredient[$key] ?? null) : null;
            if (! is_string($value) || ! self::isResourceId($value)) {
                return null;
            }
            $id = $key.'|'.$value;
            $ingredients[$id] ??= ['ingredient' => [$key => $value], 'count' => 0];
            $ingredients[$id]['count'] += max(1, (int) ($ingredient['count'] ?? 1));
        }

        $results = [];
        foreach ($recipe->result ?? [] as $result) {
            $count = is_array($result) ? (int) ($result['count'] ?? 1) : 0;
            if (! is_array($result) || ! is_string($result['item'] ?? null) || ! self::isResourceId($result['item'])
                || $count < 1 || $count > self::MAX_STACK) {
                return null;
            }
            $results[] = ['id' => $result['item'], 'count' => $count];
        }

        $machine = (string) $recipe->machine;
        if (! self::isResourceId($machine)) {
            return null;
        }

        $milestoneKey = $recipe->milestoneUnlock?->milestone?->key;
        if ($ingredients === [] || $results === [] || ! self::isGateKey($milestoneKey)) {
            return null;
        }

        $body = [
            'type' => 'arffornia:machine',
            'machine' => $machine,
            'stage' => self::milestoneStage($milestoneKey),
            'ingredients' => array_values($ingredients),
            'results' => $results,
        ];
        if ((int) $recipe->energy > 0) {
            $body['energy'] = (int) $recipe->energy;
        }
        if ((int) $recipe->time > 0) {
            $body['time'] = (int) $recipe->time;
        }

        return $body;
    }
}
