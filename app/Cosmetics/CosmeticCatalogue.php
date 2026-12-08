<?php

namespace App\Cosmetics;

use App\Models\Cosmetic;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Loads the cosmetics catalogue from `resources/cosmetics/catalogue.json` (spec 027 P8: content is data). New keys
 * are created; an existing key changes only when the file carries a higher `asset_version`, so an admin edit is not
 * overwritten by a later deploy.
 */
class CosmeticCatalogue
{
    /** @return array{created: int, updated: int, unchanged: int} */
    public function seed(string $path): array
    {
        $document = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $entries = $this->validate($document['cosmetics'] ?? null);
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0];

        DB::transaction(function () use ($entries, &$counts) {
            foreach ($entries as $entry) {
                $existing = Cosmetic::find($entry['key']);
                if ($existing !== null && $existing->asset_version >= $entry['asset_version']) {
                    $counts['unchanged']++;

                    continue;
                }
                ($existing ?? new Cosmetic(['key' => $entry['key']]))->fill($entry)->save();
                $counts[$existing === null ? 'created' : 'updated']++;
            }
        });

        return $counts;
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    public function validate(mixed $entries): array
    {
        $text = fn (bool $required) => [$required ? 'required' : 'nullable', 'array:en,fr'];
        $data = Validator::make(['cosmetics' => $entries], [
            'cosmetics' => ['required', 'array', 'list'],
            'cosmetics.*.key' => ['required', 'string', 'max:128', 'regex:'.Cosmetic::KEY_PATTERN, 'distinct'],
            'cosmetics.*.slot' => ['required', Rule::in([...Cosmetic::PLAYER_SLOTS, ...Cosmetic::TEAM_SLOTS])],
            'cosmetics.*.name' => $text(true),
            'cosmetics.*.name.en' => ['required', 'string', 'max:80'],
            'cosmetics.*.name.fr' => ['required', 'string', 'max:80'],
            'cosmetics.*.description' => $text(true),
            'cosmetics.*.description.en' => ['required', 'string', 'max:300'],
            'cosmetics.*.description.fr' => ['required', 'string', 'max:300'],
            'cosmetics.*.earn' => $text(false),
            'cosmetics.*.earn.en' => ['required_with:cosmetics.*.earn', 'string', 'max:200'],
            'cosmetics.*.earn.fr' => ['required_with:cosmetics.*.earn', 'string', 'max:200'],
            'cosmetics.*.rarity' => ['required', Rule::in(Cosmetic::RARITIES)],
            'cosmetics.*.price' => ['present', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'cosmetics.*.species' => ['nullable', 'string', 'regex:/^[a-z0-9_]{1,64}$/'],
            'cosmetics.*.supporter_style' => ['boolean'],
            'cosmetics.*.event_only' => ['boolean'],
            'cosmetics.*.available_from' => ['nullable', 'date'],
            'cosmetics.*.available_until' => ['nullable', 'date'],
            'cosmetics.*.asset_version' => ['required', 'integer', 'min:1'],
            'cosmetics.*.status' => ['required', Rule::in([Cosmetic::STATUS_DRAFT, Cosmetic::STATUS_PUBLISHED, Cosmetic::STATUS_RETIRED])],
        ])->validate();

        $errors = [];
        foreach ($data['cosmetics'] as $i => $entry) {
            [$slot] = explode('/', substr($entry['key'], strlen('arffornia:')), 2);
            if ($slot !== $entry['slot']) {
                $errors["cosmetics.{$i}.key"] = "The key of {$entry['key']} does not start with its slot {$entry['slot']}.";
            }
            if (! empty($entry['available_from']) && ! empty($entry['available_until'])
                && strtotime($entry['available_until']) <= strtotime($entry['available_from'])) {
                $errors["cosmetics.{$i}.available_until"] = "{$entry['key']} ends before it starts.";
            }
            if ($entry['slot'] === 'pet' && empty($entry['species'])) {
                $errors["cosmetics.{$i}.species"] = "Pet {$entry['key']} needs a species (its ability).";
            }
            if (($entry['price'] ?? null) !== null && empty($entry['earn'])) {
                // Spec 027 P6: every cosmetic sold says how to get it by playing.
                $errors["cosmetics.{$i}.earn"] = "{$entry['key']} has a price but no earn hint.";
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return array_map(fn (array $e) => $e + ['supporter_style' => false, 'event_only' => false, 'earn' => null, 'species' => null], $data['cosmetics']);
    }
}
