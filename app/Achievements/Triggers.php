<?php

namespace App\Achievements;

/**
 * Trigger types an achievement may name, and the side that evaluates each (spec 024). The game ones are the
 * tutorial engine's (023) plus the achievement ones; a new type is a code change here and in the mod.
 */
final class Triggers
{
    public const GAME = [
        'place_block', 'break_block', 'interact_block', 'item_crafted', 'item_obtained', 'machine_output',
        'multiblock_formed', 'milestone_delivered', 'stage_opened', 'recipe_locked', 'team_joined', 'claim_entered',
        'tutorial_completed', 'crate_opened', 'advancement_earned', 'stat_reached', 'player_died', 'entity_killed', 'biomes_explored',
    ];

    public const WEB = ['vote_cast', 'streak_reached', 'account_created_before', 'role_held'];

    public const ADMIN = ['admin_grant', 'event_result'];

    public const CONDITIONS = [
        'all', 'any', 'not', 'has_item', 'stage_at_least', 'in_team', 'team_has', 'permission',
        'dimension', 'time_of_day', 'block_nearby', 'first_on_server',
    ];

    /** The mod's TriggerFields.java: the events that say where, so distinct_positions means something. */
    public const POSITIONED = ['place_block', 'break_block', 'interact_block', 'machine_unpowered', 'multiblock_formed', 'elevator_built', 'player_died'];

    /** Actions a player can repeat for free; a counter on them must count distinct positions. */
    public const LOOPABLE = ['place_block', 'break_block', 'interact_block'];

    public static function side(string $trigger): ?string
    {
        return match (true) {
            in_array($trigger, self::GAME, true) => 'game',
            in_array($trigger, self::WEB, true) => 'web',
            in_array($trigger, self::ADMIN, true) => 'admin',
            default => null,
        };
    }
}
