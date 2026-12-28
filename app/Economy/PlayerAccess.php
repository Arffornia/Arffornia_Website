<?php

namespace App\Economy;

use App\Models\ServiceAccount;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Who may act on a player's economy (spec 027 Endpoints): the game server (service account with `reward_service`),
 * the player themselves (website session or launcher token), or an admin.
 */
final class PlayerAccess
{
    public const GAME_SERVER_ROLE = 'reward_service';

    public static function isGameServer(?Authenticatable $caller): bool
    {
        return $caller instanceof ServiceAccount && $caller->hasRole(self::GAME_SERVER_ROLE);
    }

    public static function isAdmin(?Authenticatable $caller): bool
    {
        return ($caller instanceof User || $caller instanceof ServiceAccount) && $caller->hasRole('admin');
    }

    public static function isOwner(?Authenticatable $caller, User $player): bool
    {
        return $caller instanceof User && $caller->id === $player->id;
    }

    /** Balance and waiting keys on the profile: stricter than the wallet, an admin's token or session does not open them. */
    public static function canSeeOnProfile(?Authenticatable $caller, User $player): bool
    {
        return self::isGameServer($caller) || self::isOwner($caller, $player);
    }

    public static function canRead(?Authenticatable $caller, User $player): bool
    {
        return self::isGameServer($caller) || self::isOwner($caller, $player) || self::isAdmin($caller);
    }
}
