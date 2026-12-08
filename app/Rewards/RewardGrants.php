<?php

namespace App\Rewards;

use App\Models\PendingReward;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Queues a reward for the game server (`pending_rewards`), once per grant key. The website entries (Arffs,
 * cosmetics) are applied in the same transaction.
 */
class RewardGrants
{
    /**
     * @param  list<array<string, mixed>>  $contents
     * @param  array{en: string, fr: string}|null  $label
     */
    public function queue(User $user, array $contents, string $source, ?string $grantKey, ?array $label = null, bool $announce = true): PendingReward
    {
        $contents = RewardCatalog::validate($contents);

        if ($grantKey !== null && ($existing = PendingReward::where('grant_key', $grantKey)->first()) !== null) {
            return $existing;
        }

        try {
            // Its own transaction (a savepoint inside the caller's), so a lost race on the grant key rolls back only
            // this insert and the winner's row is returned.
            return DB::transaction(fn () => PendingReward::create([
                'user_id' => $user->id,
                'contents' => $contents,
                'commands' => LegacyCommandConverter::toLegacyCommands($contents),
                'status' => PendingReward::STATUS_PENDING,
                'source' => $source,
                'announce' => $announce,
                'label' => $label,
                'grant_key' => $grantKey,
            ]));
        } catch (UniqueConstraintViolationException $e) {
            return PendingReward::where('grant_key', $grantKey)->first() ?? throw $e;
        }
    }
}
