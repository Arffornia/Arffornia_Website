<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A path quest (spec 027): `document` holds `name` (`{en, fr}`), `criteria` in the trigger format of specs 023 and 024
 * and `target`, and `waits_for` when the goal to finish first depends on the pack. XP and Arffs come from here, never from the game server.
 *
 * @property int $id
 * @property string $key
 * @property string $path
 * @property string $band
 * @property int $xp
 * @property int $arffs
 * @property array<string, mixed> $document
 * @property int $version
 * @property string $status
 */
class PathQuest extends Model
{
    public const STATUS_PUBLISHED = 'published';

    protected $guarded = ['id'];

    protected $casts = [
        'document' => 'array',
        'xp' => 'integer',
        'arffs' => 'integer',
        'version' => 'integer',
    ];

    /**
     * The document for the pack the site is configured for: the goal of `waits_for` becomes a plain `team_has` condition.
     *
     * @return array<string, mixed>
     */
    public function forPack(): array
    {
        $document = $this->document;
        $goal = $document['waits_for'][(string) config('site.pack')] ?? null;
        if ($goal !== null) {
            $document['criteria']['conditions'][] = ['type' => 'team_has', 'milestone' => $goal];
        }
        unset($document['waits_for']);

        return $document;
    }
}
