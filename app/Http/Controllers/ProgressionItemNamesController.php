<?php

namespace App\Http\Controllers;

use App\Progression\SnapshotStore;
use App\Wiki\WikiRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The game's display names of the items the published model names, for the progression graph. */
class ProgressionItemNamesController extends Controller
{
    public function __invoke(Request $request, SnapshotStore $snapshots): JsonResponse
    {
        $locale = $request->validate(['locale' => 'required|in:en,fr'])['locale'];
        if (config('progression.source') === 'api') {
            $snapshot = $snapshots->current();
            $model = [$snapshot?->milestones, $snapshot?->stages];
        } else {
            $model = json_decode((string) file_get_contents(public_path('progression-fixture/model.json')), true);
        }
        $names = WikiRepository::fromConfig();
        $found = [];
        foreach (self::items($model) as $item) {
            $name = $names->knownItemName($item, $locale);
            if ($name !== null) {
                $found[$item] = $name;
            }
        }

        return response()->json((object) $found)->header('Cache-Control', 'public, max-age=60');
    }

    /** @return array<int, string> */
    private static function items(array $model): array
    {
        $items = [];
        array_walk_recursive($model, function ($value, $key) use (&$items) {
            if ($key === 'item' && is_string($value)) {
                $items[$value] = true;
            }
        });

        return array_keys($items);
    }
}
