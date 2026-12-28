<?php

namespace App\Content;

use App\Achievements\Triggers;
use App\Progression\Finding;
use App\Rewards\RewardCatalog;
use Illuminate\Validation\ValidationException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * `check-content` of spec 027: paths, kits and quests against their schemas, the mod's quest grammar (the trigger
 * registry), the pack's items and the progression model (the content facts), the denylist and the pacing rules.
 * A published quest breaking a rule is an error; a draft one a warning, since drafts never reach the mod.
 */
final class ContentLint
{
    public const SPACE_ELEVATOR = 'arffornia:space_elevator';

    private const SCHEMAS = ['paths', 'path-quests', 'kit', 'contracts'];

    /**
     * Triggers a shared contract may count. The others would let one player fill it: a machine fires for every online
     * teammate, and an item can be dropped and picked up, or a block placed and taken back, for ever.
     */
    private const CONTRACT_TRIGGERS = ['item_crafted', 'entity_killed'];

    /** @var array<string, mixed> */
    private array $registry;

    /** @var list<array{pattern: string, reason: string}> */
    private array $denylist;

    /** @var array<string, string> item => why a path kit may hold it before its stage */
    private array $kitWaivers;

    /**
     * @param  array<string, mixed>|null  $registry  the trigger registry document, resources/content by default
     * @param  array<string, mixed>|null  $denylist  the denylist document, resources/content by default
     */
    public function __construct(?array $registry = null, ?array $denylist = null)
    {
        $this->registry = $registry ?? self::read(resource_path('content/trigger-registry.json'));
        $denylist ??= self::read(resource_path('content/denylist.json'));
        $this->denylist = $denylist['entries'];
        $this->kitWaivers = array_column($denylist['kit_waivers'] ?? [], 'reason', 'item');
    }

    /** @return list<Finding> */
    public function lint(ContentSet $set, ContentFacts $facts): array
    {
        $findings = [
            ...$this->schema('paths', $set->paths, 'paths.json'),
            ...$this->schema('path-quests', $set->quests, 'quests.json'),
        ];
        foreach ($set->kits as $id => $kit) {
            $findings = [...$findings, ...$this->schema('kit', $kit, "kit:{$id}")];
        }
        if ($set->contracts !== null) {
            $findings = [...$findings, ...$this->schema('contracts', $set->contracts, 'contracts/catalogue.json')];
        }
        if ($findings !== []) {
            return $findings;
        }

        if ($facts->isEmpty()) {
            $findings[] = new Finding('warning', 'facts_missing', 'content-facts', 'no content facts: item, gate and denylist checks skipped (php artisan content:facts)');
        } elseif (! $facts->isComplete) {
            $findings[] = new Finding('error', 'facts_stale', 'content-facts', 'reach.json or world.json is missing, or reach.json comes from another model than progression.json: run scripts/content/world_facts.py with the same --model');
        }

        return [
            ...$findings,
            ...$this->paths($set),
            ...$this->kits($set, $facts),
            ...$this->quests($set, $facts),
            ...$this->contracts($set->contracts['contracts'] ?? [], $facts),
            ...$this->firstEvening($set, $facts),
            ...$this->pacing($set),
            ...$this->staleDenylist($facts),
        ];
    }

    /** @return list<Finding> */
    private function schema(string $name, array $document, string $subject): array
    {
        $id = "https://arffornia.com/schemas/{$name}.schema.json";
        $validator = new Validator;
        $validator->setMaxErrors(20);
        foreach (self::SCHEMAS as $schema) {
            $validator->resolver()->registerFile("https://arffornia.com/schemas/{$schema}.schema.json", resource_path("schemas/{$schema}.schema.json"));
        }
        $result = $validator->validate(json_decode(json_encode($document, JSON_THROW_ON_ERROR)), $id);
        if ($result->isValid()) {
            return [];
        }

        $findings = [];
        foreach ((new ErrorFormatter)->format($result->error(), true) as $pointer => $messages) {
            foreach ((array) $messages as $message) {
                $findings[] = new Finding('error', 'schema', $subject.($pointer === '' ? '' : " {$pointer}"), $message);
            }
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function paths(ContentSet $set): array
    {
        $findings = [];
        $levels = array_map('intval', array_keys(config('paths.levels')));
        foreach ($set->pathsByKey() as $key => $path) {
            $subject = "path:{$key}";
            if (array_column($path['levels'], 'level') !== $levels) {
                $findings[] = new Finding('error', 'levels', $subject, 'levels must be '.implode(', ', $levels).' in order, as in config/paths.php');
            }
            foreach ($path['levels'] as $level) {
                if (! isset($set->kits[$level['kit']])) {
                    $findings[] = new Finding('error', 'kit_missing', $subject, "level {$level['level']} names kit {$level['kit']}, which has no file");
                }
                foreach ($level['cosmetics'] as $cosmetic) {
                    if (! in_array($cosmetic, $set->cosmetics, true)) {
                        $findings[] = new Finding('error', 'cosmetic_unknown', $subject, "level {$level['level']} gives {$cosmetic}, which is not in the cosmetics catalogue");
                    }
                }
            }
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function kits(ContentSet $set, ContentFacts $facts): array
    {
        $owners = [];
        $firstKits = [];
        foreach ($set->pathsByKey() as $key => $path) {
            foreach ($path['levels'] as $level) {
                $owners[$level['kit']] = $key;
                if ($level['level'] <= 2) {
                    $firstKits[] = $level['kit'];
                }
            }
        }

        $findings = [];
        foreach ($set->kits as $id => $kit) {
            $subject = "kit:{$id}";
            if ($kit['id'] !== $id) {
                $findings[] = new Finding('error', 'kit_id', $subject, "the file is {$id}.json but its id is {$kit['id']}");
            }
            try {
                RewardCatalog::validate($kit['contents']);
            } catch (ValidationException $exception) {
                $findings[] = new Finding('error', 'kit_invalid', $subject, (string) collect($exception->errors())->flatten()->first());
            }
            $isPathKit = isset($owners[$id]);
            $extras = array_diff(array_column($kit['contents'], 'type'), ['item']);
            if ($isPathKit && $extras !== []) {
                $findings[] = new Finding('error', 'kit_farmable', $subject, 'a path kit holds items only, not '.implode(', ', array_unique($extras)).': an account reset or a second account would pay it again');
            }
            foreach ($kit['contents'] as $entry) {
                if (($entry['type'] ?? null) !== 'item' || ! is_string($entry['item'] ?? null)) {
                    continue;
                }
                $item = $entry['item'];
                if ($item === self::SPACE_ELEVATOR) {
                    $findings[] = new Finding('error', 'space_elevator', $subject, 'no kit ever holds the Space Elevator');
                }
                if (isset($owners[$id]) && ! in_array(self::namespace($item), $set->allowedNamespaces($owners[$id]), true)) {
                    $findings[] = new Finding('error', 'path_scope', $subject, "{$item} is not from a mod of the {$owners[$id]} path (paths.json mods)");
                }
                if ($facts->isEmpty()) {
                    continue;
                }
                if (! $facts->hasItem($item)) {
                    $findings[] = new Finding('error', 'item_unknown', $subject, "{$item} is not an item of the pack");
                }
                if (isset($facts->unlocks[$item])) {
                    $gate = $facts->unlocks[$item];
                    $findings[] = new Finding('error', 'kit_gated', $subject, "{$item} is unlocked by milestone {$gate['milestone']} (stage {$gate['stage']}); kits never hold gated items");
                }
                if ($isPathKit && ! isset($facts->unlocks[$item])) {
                    $findings = [...$findings, ...$this->kitAheadOfProgression($subject, $entry, in_array($id, $firstKits, true), $facts)];
                }
                if (($reason = $this->denied($item)) !== null) {
                    $findings[] = new Finding('error', 'denylisted', $subject, "{$item} is on the denylist ({$reason})");
                }
            }
        }

        return $findings;
    }

    /**
     * A path kit never does a milestone's work: nothing in it needs one, and it hands over no real share of a delivery.
     * The kits of levels 1 and 2 hold up with the core mods alone.
     *
     * @return list<Finding>
     */
    private function kitAheadOfProgression(string $subject, array $entry, bool $isFirstKit, ContentFacts $facts): array
    {
        $item = $entry['item'];
        $findings = [];
        if ($isFirstKit && ! in_array(self::namespace($item), $facts->coreMods, true)) {
            $findings[] = new Finding('error', 'core_mods', $subject, "{$item} is not from a core mod (paths.json core_mods); the kits of levels 1 and 2 hold core items only");
        }
        $reaches = $isFirstKit ? [$facts->reach($item), $facts->coreReach($item)] : [$facts->reach($item)];
        $stage = in_array(null, $reaches, true) ? null : max($reaches);
        if ($stage !== 0 && ! isset($this->kitWaivers[$item])) {
            $findings[] = new Finding('error', 'kit_reach', $subject, $stage === null
                ? "no recipe or drop gives {$item}, so the kit would be its only source"
                : "{$item} cannot be made before stage {$stage}; the kit would skip the milestones it needs");
        }
        $delivery = $facts->deliveries[$item] ?? null;
        $count = (int) ($entry['count'] ?? 1);
        if ($delivery !== null && $count > $delivery['count'] * (float) config('paths.kit_delivery_share')) {
            $findings[] = new Finding('error', 'kit_delivery', $subject, "{$count} {$item} do part of milestone {$delivery['milestone']}, which asks for {$delivery['count']}");
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function quests(ContentSet $set, ContentFacts $facts): array
    {
        $findings = [];
        $paths = $set->pathsByKey();
        $seen = [];
        foreach ($set->questList() as $quest) {
            $key = $quest['key'];
            if (isset($seen[$key])) {
                $findings[] = new Finding('error', 'duplicate_key', $key, 'the key is used twice');
            }
            $seen[$key] = true;
            if (! isset($paths[$quest['path']])) {
                $findings[] = new Finding('error', 'path_unknown', $key, "path {$quest['path']} is not in paths.json");

                continue;
            }
            if (! str_starts_with($key, "arffornia:{$quest['path']}/")) {
                $findings[] = new Finding('error', 'key_path', $key, "the key must start with arffornia:{$quest['path']}/");
            }
            if ($quest['status'] === 'retired') {
                continue;
            }
            $severity = $quest['status'] === 'published' ? 'error' : 'warning';
            foreach ($this->questRules($quest, $set, $facts) as [$code, $message, $always]) {
                $findings[] = new Finding($always ?? $severity, $code, $key, $message);
            }
        }

        return $findings;
    }

    /**
     * The rules of one quest, as [code, message, severity override or null].
     *
     * @return list<array{0: string, 1: string, 2: string|null}>
     */
    private function questRules(array $quest, ContentSet $set, ContentFacts $facts): array
    {
        $out = [];
        [$min, $max] = config("paths.band_xp.{$quest['band']}");
        if ($quest['xp'] < $min || $quest['xp'] > $max) {
            $out[] = ['band_xp', "a {$quest['band']} quest gives {$min} to {$max} XP, not {$quest['xp']}", null];
        }
        [$minArffs, $maxArffs] = [(int) config('paths.quest_arffs.min'), (int) config('paths.quest_arffs.max')];
        if ($quest['arffs'] < $minArffs || $quest['arffs'] > $maxArffs) {
            $out[] = ['arffs', "a quest gives {$minArffs} to {$maxArffs} Arffs, not {$quest['arffs']}", null];
        }

        return [...$out, ...$this->criteriaRules($quest['criteria'], $quest['target'], $facts, $set->allowedNamespaces($quest['path']),
            "a mod of the {$quest['path']} path (paths.json mods)", $quest['band'] === 'early')];
    }

    /**
     * The weekly contracts: the quest grammar, plus what keeps a shared goal fair.
     *
     * @param  list<array<string, mixed>>  $contracts
     * @return list<Finding>
     */
    private function contracts(array $contracts, ContentFacts $facts): array
    {
        $findings = [];
        $seen = [];
        foreach ($contracts as $contract) {
            $subject = "contract:{$contract['key']}";
            $criteria = $contract['criteria'];
            if (isset($seen[$contract['key']])) {
                $findings[] = new Finding('error', 'duplicate_key', $subject, 'the key is used twice');
            }
            $seen[$contract['key']] = true;
            if (! in_array($criteria['trigger'], self::CONTRACT_TRIGGERS, true)) {
                $findings[] = new Finding('error', 'contract_trigger', $subject, 'a contract counts only '.implode(' or ', self::CONTRACT_TRIGGERS).", not {$criteria['trigger']}: one player could fill it for everyone");
            }
            if (! isset($criteria['item']) && ! isset($criteria['entity'])) {
                $findings[] = new Finding('error', 'contract_target', $subject, 'the criteria name no item and no entity, so anything counts');
            }
            foreach ($this->criteriaRules($criteria, $contract['target'], $facts, $facts->coreMods, 'a core mod (paths.json core_mods)') as [$code, $message, $severity]) {
                $findings[] = new Finding($severity ?? 'error', $code, $subject, $message);
            }
            foreach (['icon', 'decor'] as $field) {
                if (! $facts->isEmpty() && ! $facts->hasItem($contract[$field])) {
                    $findings[] = new Finding('error', 'item_unknown', $subject, "{$field} {$contract[$field]} is not an item of the pack");
                }
            }
            if (isset($facts->unlocks[$contract['decor']]) || isset($facts->deliveries[$contract['decor']]) || $this->isDenied($contract['decor'])) {
                $findings[] = new Finding('error', 'contract_reward', $subject, "{$contract['decor']} moves a progression forward; a contract gives decoration only");
            }
        }
        if ($contracts !== [] && array_filter($contracts, fn (array $contract) => ($contract['criteria']['conditions'] ?? []) === []) === []) {
            $findings[] = new Finding('error', 'contract_stage_one', 'contracts', 'no contract is open to a group at stage 1');
        }

        return $findings;
    }

    /**
     * What quests and contracts share: the mod must see the action, and the player must be able to do it.
     *
     * @param  array<string, mixed>  $criteria
     * @param  list<string>  $namespaces  mods the targets may come from, named by $scope in the message
     * @return list<array{0: string, 1: string, 2: string|null}>
     */
    private function criteriaRules(array $criteria, int $target, ContentFacts $facts, array $namespaces, string $scope, bool $isEarly = false): array
    {
        $out = [];
        $triggerName = $criteria['trigger'];
        $trigger = $this->registry['triggers'][$triggerName] ?? null;

        if ($trigger === null) {
            $out[] = ['trigger_unknown', "the mod has no trigger {$triggerName}", null];

            return $out;
        }
        if (($trigger['status'] ?? 'emitted') === 'planned') {
            // Its event fields are not fixed until the mod emits it, so its arguments cannot be checked yet.
            $out[] = ['trigger_planned', "trigger {$triggerName} is planned by spec {$trigger['spec']} but the mod does not emit it yet", null];

            return $out;
        }

        $fields = $trigger['fields'];
        $targets = [];
        foreach ($criteria as $argument => $value) {
            if (in_array($argument, $this->registry['reserved'], true)) {
                continue;
            }
            if (! is_scalar($value)) {
                $out[] = ['argument_shape', "argument {$argument} is not a string, number or boolean; the mod's matcher skips it, so it never narrows the trigger", null];

                continue;
            }
            $field = str_starts_with($argument, 'min_') ? substr($argument, 4) : $argument;
            $kind = $fields[$field] ?? null;
            if ($kind === null) {
                $out[] = ['argument_unknown', "trigger {$triggerName} has no field {$field} (it has: ".(implode(', ', array_keys($fields)) ?: 'none').')', null];

                continue;
            }
            if ($field !== $argument && $kind !== 'number') {
                $out[] = ['argument_shape', "{$argument} is a lower bound, but {$field} is not a number", null];
            } elseif (is_bool($value) && $kind !== 'boolean') {
                $out[] = ['argument_shape', "{$argument} is true or false, but {$field} is a {$kind}", null];
            } elseif ($value === false) {
                $out[] = ['argument_shape', "{$argument}: false matches every event, because the mod only checks true", null];
            }
            if ($kind === 'string' && ! $facts->isEmpty() && ($message = $this->unknownValue($field, (string) $value, $facts)) !== null) {
                $out[] = ['value_unknown', $message, null];
            }
            if (in_array($kind, ['item', 'block'], true) && is_string($value)) {
                $targets[] = $value;
                if (! $facts->isEmpty() && ! $facts->hasItem($value)) {
                    $out[] = ['item_unknown', "{$value} is not an item or block of the pack", null];
                } elseif (! $facts->isEmpty() && $kind === 'block' && ! $facts->isBlock($value)) {
                    $out[] = ['not_a_block', "{$value} is an item, and {$argument} is a block", null];
                }
                if (! in_array(self::namespace($value), $namespaces, true)) {
                    $out[] = ['path_scope', "{$value} is not from {$scope}", null];
                }
            }
        }

        foreach (array_diff($trigger['required'] ?? [], array_keys($criteria)) as $missing) {
            $out[] = ['argument_missing', "trigger {$triggerName} never fires without {$missing}", null];
        }
        if ($target > 1 && in_array($triggerName, Triggers::LOOPABLE, true) && ($criteria['distinct_positions'] ?? false) !== true) {
            $out[] = ['loopable_counter', "a counter on {$triggerName} needs distinct_positions: true, or one block used again and again finishes it", null];
        }
        if (($criteria['distinct_positions'] ?? false) === true && ! in_array($triggerName, Triggers::POSITIONED, true)) {
            $out[] = ['distinct_positions', "trigger {$triggerName} has no position, so the mod skips every event and the quest never moves", null];
        }
        if (($criteria['distinct_positions'] ?? false) === true && ($criteria['count'] ?? null) === null) {
            $out[] = ['distinct_positions', 'distinct_positions needs count, or the mod refuses the quest', null];
        }
        if ($target > 1 && $triggerName === 'item_obtained') {
            $out[] = ['pickup_counter', 'item_obtained cannot count: a dropper, a broken container or a merged stack hides where an item comes from, so one item picked up again and again finishes it', null];
        }

        if ($triggerName === 'biomes_explored' && ! $facts->isEmpty() && $target > $facts->biomes) {
            $out[] = ['target_out_of_reach', "the game counts {$facts->biomes} biomes, not {$target}", null];
        }

        $count = $criteria['count'] ?? null;
        if (is_string($count) && ($fields[$count] ?? null) !== 'number') {
            $out[] = ['count_field', "count sums field {$count}, which trigger {$triggerName} does not have as a number", null];
        }
        $counts = $count === true || is_string($count) || ($trigger['progress'] ?? null) === 'value';
        if ($target > 1 && ! $counts) {
            $out[] = ['target_without_count', "target {$target} needs count (each firing counts) or a trigger with a value", null];
        }

        $conditions = $criteria['conditions'] ?? [];
        foreach ($conditions as $condition) {
            foreach ($this->conditionErrors($condition, $facts) as $message) {
                $out[] = ['condition', $message, null];
            }
        }

        if (! $facts->isEmpty()) {
            foreach ($targets as $id) {
                foreach ($this->gateRules($id, $conditions, $facts) as $rule) {
                    $out[] = $rule;
                }
                if ($facts->hasItem($id)) {
                    $out = [...$out, ...$this->targetRules($triggerName, $id, $conditions, $isEarly, $facts)];
                }
            }
        }

        return $out;
    }

    /** Why a named value cannot be proven to exist, or null. */
    private function unknownValue(string $field, string $value, ContentFacts $facts): ?string
    {
        return match (true) {
            $field === 'advancement' => $facts->hasAdvancement($value) ? null : "no mod of the pack has the advancement {$value}",
            $field === 'milestone' => isset($facts->milestones[$value]) ? null : "milestone {$value} is not in the progression model",
            default => in_array($value, $this->registry['values'][$field] ?? [], true) ? null : "{$field} {$value} is not in the trigger registry (values.{$field})",
        };
    }

    /**
     * The mod must be able to see the action, and the player must be able to do it when the quest shows.
     *
     * @return list<array{0: string, 1: string, 2: string|null}>
     */
    private function targetRules(string $trigger, string $target, array $conditions, bool $isEarly, ContentFacts $facts): array
    {
        $out = [];
        if ($trigger === 'item_crafted' && ! $facts->isCraftedAtTable($target)) {
            $out[] = ['craft_unseen', "no crafting-table recipe makes {$target}, and the mod sees no other craft", null];
        }
        if ($trigger === 'item_obtained' && ! $facts->drops($target)) {
            $out[] = ['pickup_unseen', "item_obtained counts what a player picks up from the ground, and nothing drops {$target}", null];
        }

        if (! in_array($trigger, ['item_crafted', 'item_obtained', 'place_block'], true)) {
            // The world may hold it already (a waystone in a village), so making it is not the question.
            return $out;
        }
        $stage = $this->requiredStage($conditions, $facts);
        $reach = $facts->reach($target);
        if ($reach === null) {
            $out[] = ['quest_reach', "no recipe or drop gives {$target}", null];
        } elseif ($reach > $stage && ! isset($facts->unlocks[$target])) {
            $out[] = ['quest_reach', "{$target} cannot be made before stage {$reach}: add stage_at_least {$reach}", null];
        }
        if ($isEarly) {
            if (! in_array(self::namespace($target), $facts->coreMods, true)) {
                $out[] = ['core_mods', "{$target} is not from a core mod (paths.json core_mods); early quests use core mods only", null];
            } elseif ($facts->coreReach($target) === null || $facts->coreReach($target) > max(1, $stage)) {
                $out[] = ['core_mods', "{$target} cannot be made at stage 1 with the core mods alone", null];
            }
        }

        return $out;
    }

    /** The stage the conditions of a quest wait for, 0 for none. */
    private function requiredStage(array $conditions, ContentFacts $facts): int
    {
        $stage = 0;
        foreach ($this->flatten($conditions) as $condition) {
            if ($condition['type'] === 'stage_at_least' && is_int($condition['n'] ?? null)) {
                $stage = max($stage, $condition['n']);
            }
            if ($condition['type'] === 'team_has' && is_string($condition['milestone'] ?? null)) {
                $stage = max($stage, $facts->milestones[$condition['milestone']] ?? 0);
            }
        }

        return $stage;
    }

    /**
     * A gated target needs a condition that hides the quest until the team can reach it; a condition stricter than
     * the gate hides a goal for no reason.
     *
     * @return list<array{0: string, 1: string, 2: string|null}>
     */
    private function gateRules(string $target, array $conditions, ContentFacts $facts): array
    {
        $gate = $facts->unlocks[$target] ?? null;
        $stage = $this->requiredStage($conditions, $facts);
        $milestones = array_column(array_filter($this->flatten($conditions), fn ($condition) => $condition['type'] === 'team_has'), 'milestone');

        if ($gate === null) {
            return $stage > max(1, $facts->reach($target) ?? 0)
                ? [['gate_unneeded', "{$target} is not gated, yet the quest waits for stage {$stage}", 'warning']]
                : [];
        }
        if (! in_array($gate['milestone'], $milestones, true) && $stage < $gate['stage']) {
            return [['quest_gated', "{$target} is unlocked by milestone {$gate['milestone']} (stage {$gate['stage']}): add {\"type\": \"team_has\", \"milestone\": \"{$gate['milestone']}\"} or stage_at_least {$gate['stage']}", null]];
        }
        if ($stage > max($gate['stage'], $facts->reach($target) ?? 0)) {
            return [['gate_stricter', "{$target} is reachable at stage {$gate['stage']} ({$gate['milestone']}), but the quest waits for stage {$stage}", 'warning']];
        }

        return [];
    }

    /**
     * The checks of the mod's Conditions.validate, plus ids the content facts can prove.
     *
     * @return list<string>
     */
    private function conditionErrors(mixed $condition, ContentFacts $facts): array
    {
        if (! is_array($condition) || ! is_string($condition['type'] ?? null)) {
            return ['a condition is an object with a type'];
        }
        $type = $condition['type'];
        $required = $this->registry['conditions'][$type] ?? null;
        if ($required === null) {
            return ["the mod has no condition {$type}"];
        }
        $errors = [];
        foreach ($required as $argument) {
            if (! array_key_exists($argument, $condition)) {
                $errors[] = "condition {$type} needs {$argument}";
            }
        }
        foreach (array_keys($condition, null, true) as $argument) {
            $errors[] = "condition {$type}: {$argument} is null, and the mod refuses the quest";
        }
        if ($type === 'team_has' && isset($condition['milestone']) === isset($condition['block'])) {
            $errors[] = 'condition team_has needs exactly one of milestone or block';
        }
        if ($type === 'team_has' && isset($condition['min_phase']) && ! isset($condition['block'])) {
            $errors[] = 'condition team_has takes min_phase only with block';
        }
        foreach (['tutorial_status' => 'status', 'dimension' => 'dimension'] as $checked => $field) {
            if ($type === $checked && isset($condition[$field]) && ! in_array($condition[$field], $this->registry['values'][$checked] ?? [], true)) {
                $errors[] = "condition {$type}: ".json_encode($condition[$field])." is not in the trigger registry (values.{$checked})";
            }
        }
        if (! $facts->isEmpty()) {
            if ($type === 'team_has' && is_string($condition['milestone'] ?? null) && ! isset($facts->milestones[$condition['milestone']])) {
                $errors[] = "milestone {$condition['milestone']} is not in the progression model";
            }
            foreach (['item', 'block'] as $field) {
                $id = $condition[$field] ?? null;
                if (in_array($type, ['has_item', 'block_nearby', 'team_has'], true) && is_string($id) && ! str_starts_with($id, '#') && ! $facts->hasItem($id)) {
                    $errors[] = "{$id} is not an item or block of the pack";
                }
            }
        }
        if (in_array($type, ['all', 'any', 'not'], true)) {
            $nested = $condition['conditions'] ?? $condition['condition'] ?? [];
            foreach (is_array($nested) && array_is_list($nested) ? $nested : [$nested] as $child) {
                foreach ($this->conditionErrors($child, $facts) as $error) {
                    $errors[] = "{$type}: {$error}";
                }
            }
        }

        return $errors;
    }

    /**
     * Conditions that must all hold: the top level and nested `all`, never under `any` or `not`.
     *
     * @return list<array<string, mixed>>
     */
    private function flatten(array $conditions): array
    {
        $flat = [];
        foreach ($conditions as $condition) {
            if (! is_array($condition) || ! isset($condition['type'])) {
                continue;
            }
            if ($condition['type'] === 'all') {
                $nested = $condition['conditions'] ?? [];
                $flat = [...$flat, ...$this->flatten(is_array($nested) && array_is_list($nested) ? $nested : [$nested])];
            } else {
                $flat[] = $condition;
            }
        }

        return $flat;
    }

    /**
     * A new player reaches level 2 on the first evening: the tour and the early quests with no condition, whose target
     * needs no milestone, give enough XP.
     *
     * @return list<Finding>
     */
    private function firstEvening(ContentSet $set, ContentFacts $facts): array
    {
        $needed = (int) config('paths.levels')[2];
        $findings = [];
        foreach (array_keys($set->pathsByKey()) as $path) {
            $xp = (int) config('paths.tutorial_xp');
            foreach ($set->questList() as $quest) {
                $target = $quest['criteria']['item'] ?? $quest['criteria']['block'] ?? null;
                if ($quest['path'] === $path && $quest['band'] === 'early' && $quest['status'] === 'published'
                    && ($quest['criteria']['conditions'] ?? []) === [] && (! is_string($target) || $facts->coreReach($target) === 0)) {
                    $xp += $quest['xp'];
                }
            }
            if ($xp < $needed) {
                $findings[] = new Finding('error', 'first_evening', "path:{$path}", "the tour and the early quests open from the start give {$xp} XP; level 2 needs {$needed}");
            }
        }

        return $findings;
    }

    /**
     * Published quest XP plus the tour XP must reach the last level of every path, or that level needs event XP.
     *
     * @return list<Finding>
     */
    private function pacing(ContentSet $set): array
    {
        $levels = config('paths.levels');
        $last = (int) max(array_keys($levels));
        $needed = (int) $levels[$last];
        $findings = [];
        foreach (array_keys($set->pathsByKey()) as $path) {
            $xp = (int) config('paths.tutorial_xp');
            foreach ($set->questList() as $quest) {
                if ($quest['path'] === $path && $quest['status'] === 'published') {
                    $xp += $quest['xp'];
                }
            }
            if ($xp < $needed) {
                $findings[] = new Finding('warning', 'pacing', "path:{$path}", "published quests and the tour give {$xp} XP; level {$last} needs {$needed}");
            }
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function staleDenylist(ContentFacts $facts): array
    {
        if ($facts->isEmpty()) {
            return [];
        }
        $ids = $facts->ids();
        $findings = [];
        foreach ($this->denylist as $entry) {
            if (preg_grep(self::globRegex($entry['pattern']), $ids) === []) {
                $findings[] = new Finding('warning', 'denylist_stale', 'denylist.json', "pattern {$entry['pattern']} matches no item of the pack");
            }
        }

        return $findings;
    }

    public function isDenied(string $item): bool
    {
        return $this->denied($item) !== null;
    }

    private function denied(string $item): ?string
    {
        foreach ($this->denylist as $entry) {
            if (preg_match(self::globRegex($entry['pattern']), $item) === 1) {
                return $entry['reason'];
            }
        }

        return null;
    }

    private static function globRegex(string $pattern): string
    {
        return '/^'.str_replace('\*', '.*', preg_quote($pattern, '/')).'$/';
    }

    private static function namespace(string $id): string
    {
        return str_contains($id, ':') ? explode(':', $id, 2)[0] : 'minecraft';
    }

    /** @return array<string, mixed> */
    private static function read(string $file): array
    {
        return json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }
}
