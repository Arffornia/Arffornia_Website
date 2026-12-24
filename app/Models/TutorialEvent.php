<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A tutorial funnel event sent by the game server (spec 023 Telemetry).
 *
 * @property int $id
 * @property string $event_id
 * @property string $player_uuid
 * @property string $event
 * @property string|null $tutorial
 * @property int|null $version
 * @property string|null $step
 * @property int|null $step_index
 * @property int|null $seconds
 * @property string|null $outcome
 * @property string|null $entry
 * @property int|null $party_size
 * @property string|null $reason
 * @property string|null $category
 * @property string|null $detail
 * @property Carbon $occurred_at
 */
class TutorialEvent extends Model
{
    public const UPDATED_AT = null;

    public const EVENTS = ['welcome_choice', 'tutorial_started', 'tutorial_step_done', 'tutorial_left', 'tutorial_completed', 'tip_shown', 'tip_category_changed'];

    public const ENTRIES = ['card', 'gate', 'chip', 'command', 'guide', 'menu', 'resume', 'queue', 'tour', 'lesson', 'plot', 'login', 'admin', 'bot'];

    public const REASONS = ['leave', 'disconnect', 'skip_tutorial'];

    protected $guarded = [];

    protected $casts = ['occurred_at' => 'datetime'];
}
