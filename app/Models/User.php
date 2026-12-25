<?php

namespace App\Models;

use App\Casts\MillisecondTime;
use App\Models\Concerns\HasRoles;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\DatabaseNotificationCollection;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * @property int $id
 * @property string $name
 * @property mixed $password
 * @property string|null $email
 * @property int $money
 * @property int $progress_point
 * @property int $stage_id
 * @property string|null $last_connexion
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read DatabaseNotificationCollection<int, DatabaseNotification> $notifications
 * @property-read int|null $notifications_count
 * @property-read Collection<int, Vote> $votes
 * @property-read int|null $votes_count
 *
 * @method static \Database\Factories\UserFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User query()
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereLastConnexion($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereMoney($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereProgressPoint($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereStageId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereUpdatedAt($value)
 *
 * @property string $uuid
 * @property string|null $role
 * @property string $grade
 * @property int $day_streak
 * @property int $best_streak
 * @property Carbon|null $last_streak_date
 * @property bool $show_in_rankings
 * @property bool $show_badges
 * @property Carbon|null $achievements_paused_at
 * @property bool $show_online
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereDayStreak($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereGrade($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereRole($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereUuid($value)
 *
 * @property int|null $solo_progression_id
 * @property Carbon|null $team_synced_at
 * @property int|null $active_progression_id
 * @property string|null $team_id
 * @property-read Progression|null $activeProgression
 * @property-read Progression|null $soloProgression
 * @property-read Team|null $team
 * @property-read Collection<int, PersonalAccessToken> $tokens
 * @property-read int|null $tokens_count
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereActiveProgressionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereSoloProgressionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereTeamId($value)
 *
 * @mixin \Eloquent
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'uuid',
        'progress_point',
        'stage_id',
        'day_streak',
        'grade',
        'role',
        'solo_progression_id',
        'active_progression_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'remember_token',
        'show_in_rankings',
        'show_online',
        'show_badges',
        'achievements_paused_at',
    ];

    protected $attributes = [
        'show_in_rankings' => true,
        'show_online' => true,
        'show_badges' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'money' => 'integer',
            'team_synced_at' => MillisecondTime::class,
            'last_streak_date' => 'date:Y-m-d',
            'show_in_rankings' => 'boolean',
            'show_online' => 'boolean',
            'show_badges' => 'boolean',
            'achievements_paused_at' => 'datetime',
        ];
    }

    public function getVoteCount()
    {
        return $this->votes()->count();
    }

    public function votes()
    {
        return $this->hasMany(Vote::class);
    }

    public function soloProgression()
    {
        return $this->belongsTo(Progression::class, 'solo_progression_id');
    }

    public function activeProgression()
    {
        return $this->belongsTo(Progression::class, 'active_progression_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    protected function roleString(): ?string
    {
        return $this->role;
    }
}
