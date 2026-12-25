<?php

namespace App\Casts;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Laravel's `datetime` cast writes whole seconds, also in a `timestamp(3)` column. Disbanding a team moves all its
 * players within a few milliseconds, and their order matters.
 *
 * @implements CastsAttributes<Carbon, CarbonInterface>
 */
class MillisecondTime implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Carbon::parse($value)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s.v');
    }
}
