<?php

namespace App\Casts;

use App\Progression\StagedRecipes;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** The `array` cast, except that staged recipe bodies keep their verbatim JSON objects (StagedRecipes::decode). */
class StagedAwareJson implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return $value === null ? null : StagedRecipes::decode((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR);
    }
}
