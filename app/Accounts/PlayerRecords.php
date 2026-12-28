<?php

namespace App\Accounts;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Every row of the database that names a player, outside their account and their progression. A new table that names
 * players must be added here: DeleteAccountTest fails until it is.
 */
class PlayerRecords
{
    private const OWNED_BY_USER_ID = [
        'sessions', 'milestone_user', 'crash_reports', 'user_sale', 'votes', 'path_level_grants', 'path_xp_events',
        'player_paths', 'pending_rewards', 'money_ledger', 'cosmetic_loadouts', 'cosmetic_entitlements',
        'user_badge_showcase', 'user_achievement_scores', 'user_achievements', 'achievement_progress',
        'player_playtime', 'orbital_contract_deliveries', 'orbital_contract_players',
    ];

    /** @return array<string, Builder> rows about the player alone, deleted with the account */
    public function owned(User $user): array
    {
        $rows = [];
        foreach (self::OWNED_BY_USER_ID as $table) {
            $rows[$table] = DB::table($table)->where('user_id', $user->id);
        }

        return $rows + [
            'personal_access_tokens' => DB::table('personal_access_tokens')
                ->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id),
            'tutorial_events' => DB::table('tutorial_events')->where('player_uuid', $user->uuid),
            // Someone can report a problem before their website account exists.
            'problem_reports' => DB::table('problem_reports')
                ->where(fn (Builder $query) => $query->where('user_id', $user->id)->orWhere('player_uuid', $user->uuid)),
        ];
    }

    /**
     * Rows that stay, for the team or for the accounts: only their columns that name the player are emptied.
     *
     * @return list<array{table: string, clears: list<string>, rows: Builder}>
     */
    public function named(User $user): array
    {
        return [
            ['table' => 'payments', 'clears' => ['user_id'], 'rows' => DB::table('payments')->where('user_id', $user->id)],
            ['table' => 'progression_milestones', 'clears' => ['completed_by'], 'rows' => DB::table('progression_milestones')->where('completed_by', $user->uuid)],
            ['table' => 'progression_events', 'clears' => ['actor'], 'rows' => DB::table('progression_events')->where('actor', $user->uuid)],
            // The reason is free text an admin wrote about the player.
            ['table' => 'achievement_audit', 'clears' => ['user_id', 'reason'], 'rows' => DB::table('achievement_audit')->where('user_id', $user->id)],
        ];
    }

    /**
     * What the player did as an admin. The rows are about someone or something else.
     *
     * @return list<array{table: string, clears: list<string>, rows: Builder}>
     */
    public function asStaff(User $user): array
    {
        $columns = [
            ['money_ledger', 'actor_id', [$user->id]],
            ['path_xp_events', 'actor_id', [$user->id]],
            ['progression_drafts', 'created_by', [$user->id]],
            ['progression_draft_entries', 'user_id', [$user->id]],
            ['model_snapshots', 'published_by', [$user->id]],
            ['orbital_contracts', 'created_by', [$user->id]],
            // These two hold a name, with a prefix when the action came from the game.
            ['achievement_audit', 'actor', [$user->name, "game:{$user->name}"]],
            ['achievements', 'updated_by', [$user->name, "game:{$user->name}"]],
        ];

        return array_map(fn (array $entry) => [
            'table' => $entry[0], 'clears' => [$entry[1]], 'rows' => DB::table($entry[0])->whereIn($entry[1], $entry[2]),
        ], $columns);
    }
}
