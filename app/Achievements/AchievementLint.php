<?php

namespace App\Achievements;

use App\Progression\Finding;
use App\Rewards\RewardCatalog;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * The lint of spec 024: the schema, then the rules a schema cannot express. Errors block a publish.
 * Catalogue rules (hidden share, key budget) look at the document together with the rest of the published set.
 */
final class AchievementLint
{
    public const SCHEMA_ID = 'https://arffornia.com/schemas/achievement.schema.json';

    public const BUDGETS = ['name' => 32, 'description' => 90, 'hint' => 80];

    public const REWARD_TYPES = ['key', 'permission'];

    /**
     * @param  array<string, mixed>  $document
     * @param  list<AchievementDocument>  $others  the published catalogue without this id
     * @return list<Finding>
     */
    public function lint(array $document, array $others = []): array
    {
        $findings = $this->schema($document);
        if ($findings !== []) {
            return $findings;
        }
        $doc = new AchievementDocument($document);

        return [...$this->rules($doc), ...$this->catalogue($doc, $others)];
    }

    /** @return list<Finding> */
    private function schema(array $document): array
    {
        $validator = new Validator;
        $validator->setMaxErrors(20);
        $validator->resolver()->registerFile(self::SCHEMA_ID, resource_path('schemas/achievement.schema.json'));
        $result = $validator->validate(json_decode(json_encode($document, JSON_THROW_ON_ERROR)), self::SCHEMA_ID);
        if ($result->isValid()) {
            return [];
        }

        $findings = [];
        foreach ((new ErrorFormatter)->format($result->error(), true) as $pointer => $messages) {
            foreach ((array) $messages as $message) {
                $findings[] = new Finding('error', 'schema', $pointer === '' ? '/' : $pointer, $message, ['detail' => $message]);
            }
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function rules(AchievementDocument $doc): array
    {
        $id = $doc->id();
        $findings = [];
        $trigger = (string) $doc->trigger();
        $side = Triggers::side($trigger);

        if ($side === null) {
            $findings[] = new Finding('error', 'unknown_trigger', $id, "unknown trigger {$trigger}", ['trigger' => $trigger]);
        } elseif ($side !== $doc->source() && ! ($doc->source() === 'web' && $trigger === 'event_result')) {
            $findings[] = new Finding('error', 'trigger_side', $id, "trigger {$trigger} is evaluated by the {$side} side, not {$doc->source()}", ['trigger' => $trigger, 'side' => $side]);
        }

        $multiblock = $doc->criteria()['multiblock'] ?? null;
        if ($trigger === 'multiblock_formed' && $multiblock !== null && ! in_array($multiblock, $this->reportedMultiblocks(), true)) {
            $findings[] = new Finding('error', 'unknown_multiblock', $id, "the game never reports {$multiblock} formed", ['multiblock' => (string) $multiblock]);
        }

        foreach ($this->conditionTypes($doc->criteria()['conditions'] ?? []) as $type) {
            if (! in_array($type, Triggers::CONDITIONS, true)) {
                $findings[] = new Finding('error', 'unknown_condition', $id, "unknown condition {$type}", ['condition' => $type]);
            }
        }

        foreach (self::BUDGETS as $field => $max) {
            foreach (['en', 'fr'] as $locale) {
                $text = $doc->data[$field][$locale] ?? null;
                if ($text !== null && mb_strlen($text) > $max) {
                    $findings[] = new Finding('error', 'text_budget', $id, "{$field} ({$locale}) is longer than {$max} characters", ['field' => $field, 'locale' => $locale, 'max' => $max]);
                }
            }
        }

        if ($doc->visibility() === 'hidden' && ! isset($doc->data['hint'])) {
            $findings[] = new Finding('error', 'hint_missing', $id, 'a hidden achievement needs a hint');
        }

        $levels = $doc->levels();
        foreach ($levels as $index => $level) {
            if ($level['level'] !== $index + 1) {
                $findings[] = new Finding('error', 'level_order', $id, 'levels must be numbered 1, 2, 3 in order');
                break;
            }
            if ($index > 0 && $level['target'] <= $levels[$index - 1]['target']) {
                $findings[] = new Finding('error', 'level_order', $id, 'each level needs a higher target than the one before');
                break;
            }
        }

        $firstOnServer = in_array('first_on_server', $this->conditionTypes($doc->criteria()['conditions'] ?? []), true);
        foreach ($levels as $level) {
            $n = $level['level'];
            if ($level['announce'] === 'server' && in_array($level['tier'], ['bronze', 'silver'], true) && $doc->category() !== 'event' && ! $firstOnServer) {
                $findings[] = new Finding('error', 'announce_server', $id, "level {$n}: only gold, diamond, event and first-on-server achievements announce to the server", ['level' => $n]);
            }
            if ($level['rewards'] === []) {
                continue;
            }
            if ($doc->category() === 'fun' || $doc->visibility() !== 'visible') {
                $findings[] = new Finding('error', 'reward_on_fun', $id, 'fun, hidden and secret achievements never carry a reward');
            }
            if ($doc->isCounter() && $level['tier'] === 'bronze' && count($levels) > 1) {
                $findings[] = new Finding('error', 'reward_on_bronze_counter', $id, "level {$n}: the bronze level of a counter never carries a reward", ['level' => $n]);
            }
            foreach ($level['rewards'] as $reward) {
                if (! in_array($reward['type'] ?? null, self::REWARD_TYPES, true)) {
                    $findings[] = new Finding('error', 'reward_type', $id, 'rewards are crate keys or titles (permission nodes) only', ['type' => (string) ($reward['type'] ?? '')]);
                }
            }
            try {
                RewardCatalog::validate($level['rewards']);
            } catch (ValidationException $exception) {
                $findings[] = new Finding('error', 'reward_invalid', $id, "level {$n}: ".collect($exception->errors())->flatten()->first(), ['level' => $n]);
            }
        }

        if ($doc->isCounter() && in_array($trigger, Triggers::LOOPABLE, true) && ! ($doc->criteria()['distinct_positions'] ?? false)) {
            $findings[] = new Finding('error', 'loopable_counter', $id, "a counter on {$trigger} needs distinct_positions: true", ['trigger' => $trigger]);
        }

        if ($doc->isCounter() && $trigger === 'item_obtained' && max(array_column($levels, 'target')) > 1) {
            $findings[] = new Finding('error', 'pickup_counter', $id, 'item_obtained cannot count above 1: count the craft that uses the item');
        }

        $window = $doc->window();
        if ($window !== null && ! $window['until']->gt($window['from'])) {
            $findings[] = new Finding('error', 'window', $id, 'the window must end after it starts');
        }

        // Spec 030 D3: events recur every year, so a key on a dated event would fill the key budget for good.
        if ($window !== null && $doc->category() === 'event' && self::keys([$doc]) > 0) {
            $findings[] = new Finding('error', 'event_key', $id, 'a dated event achievement never gives a crate key');
        }

        return $findings;
    }

    /**
     * @param  list<AchievementDocument>  $others
     * @return list<Finding>
     */
    private function catalogue(AchievementDocument $doc, array $others): array
    {
        $all = [...array_values(array_filter($others, fn (AchievementDocument $other) => $other->id() !== $doc->id())), $doc];
        $findings = [];

        $hidden = count(array_filter($all, fn (AchievementDocument $a) => $a->visibility() !== 'visible'));
        if ($hidden * 5 > count($all)) {
            $findings[] = new Finding('error', 'hidden_share', $doc->id(), "{$hidden} of ".count($all).' achievements would be hidden or secret, more than one in five', ['hidden' => $hidden, 'total' => count($all)]);
        }

        $keys = self::keys($all);
        $budget = (int) config('achievements.key_budget');
        if ($keys > $budget) {
            $findings[] = new Finding('error', 'key_budget', $doc->id(), "the catalogue would give up to {$keys} keys per player, over the budget of {$budget}", ['keys' => $keys, 'budget' => $budget]);
        }

        return $findings;
    }

    /** @param list<AchievementDocument> $documents */
    public static function keys(array $documents): int
    {
        $keys = 0;
        foreach ($documents as $doc) {
            foreach ($doc->levels() as $level) {
                foreach ($level['rewards'] as $reward) {
                    $keys += ($reward['type'] ?? null) === 'key' ? (int) ($reward['count'] ?? 0) : 0;
                }
            }
        }

        return $keys;
    }

    /** @return list<string> */
    private function reportedMultiblocks(): array
    {
        return File::json(resource_path('content/trigger-registry.json'), JSON_THROW_ON_ERROR)['values']['multiblock'];
    }

    /** @return list<string> */
    private function conditionTypes(array $conditions): array
    {
        $types = [];
        foreach ($conditions as $condition) {
            if (! is_array($condition)) {
                continue;
            }
            $types[] = (string) ($condition['type'] ?? '');
            foreach (['conditions', 'condition'] as $nested) {
                if (isset($condition[$nested]) && is_array($condition[$nested])) {
                    $types = [...$types, ...$this->conditionTypes(array_is_list($condition[$nested]) ? $condition[$nested] : [$condition[$nested]])];
                }
            }
        }

        return $types;
    }
}
