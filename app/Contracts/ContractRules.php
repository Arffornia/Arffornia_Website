<?php

namespace App\Contracts;

/** The numbers of the orbital contract (spec 033, section 2). No database, no clock. */
final class ContractRules
{
    public const REASON_SHARE = 'share_limit';

    public const REASON_COVERED = 'goal_covered';

    public static function goal(int $activePlayers): int
    {
        $players = min(max($activePlayers, (int) config('contracts.min_players')), (int) config('contracts.max_players'));

        return $players * (int) config('contracts.crates_per_player');
    }

    /** The most one evening lifts. Rounded up, so any goal takes three evenings and never four. */
    public static function liftCap(int $goal): int
    {
        return (int) ceil($goal / 3);
    }

    /** The most one player brings while the share limit holds. */
    public static function share(int $goal): int
    {
        return max(1, intdiv($goal, 3));
    }

    /**
     * How many of the crates a player brings are taken. A player who has none in always gets one in: one crate is
     * what the reward asks for.
     *
     * @return array{accepted: int, reason: string|null}
     */
    public static function accept(int $goal, int $delivered, int $playerCrates, int $crates, bool $shareLimited): array
    {
        $room = $goal - $delivered;
        if ($room <= 0) {
            $accepted = $playerCrates === 0 ? 1 : 0;

            return ['accepted' => $accepted, 'reason' => $accepted < $crates ? self::REASON_COVERED : null];
        }

        $share = $shareLimited ? max(0, self::share($goal) - $playerCrates) : $crates;
        $accepted = min($crates, $room, $share);

        return [
            'accepted' => $accepted,
            'reason' => match (true) {
                $accepted === $crates => null,
                $accepted === $share => self::REASON_SHARE,
                default => self::REASON_COVERED,
            },
        ];
    }
}
