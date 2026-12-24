<?php

namespace Tests\Unit\Contracts;

use App\Contracts\ContractRules;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContractRulesTest extends TestCase
{
    #[DataProvider('goals')]
    public function test_the_goal_is_five_crates_per_active_player_within_bounds(int $players, int $goal): void
    {
        $this->assertSame($goal, ContractRules::goal($players));
    }

    /** @return array<string, array{int, int}> */
    public static function goals(): array
    {
        return ['nobody' => [0, 15], 'one' => [1, 15], 'three' => [3, 15], 'eight' => [8, 40], 'twenty' => [20, 100], 'sixty' => [60, 200]];
    }

    #[DataProvider('goals')]
    public function test_two_players_can_always_finish_and_one_never_can(int $players, int $goal): void
    {
        $share = ContractRules::share($goal);

        $this->assertTrue($share < $goal && 2 * $share >= $goal);
    }

    #[DataProvider('goalsToLift')]
    public function test_a_full_hold_takes_exactly_three_lifts(int $goal): void
    {
        $lifts = 0;
        for ($left = $goal; $left > 0; $left -= ContractRules::liftCap($goal)) {
            $lifts++;
        }

        $this->assertSame(3, $lifts);
    }

    /** @return array<string, array{int}> */
    public static function goalsToLift(): array
    {
        return ['15' => [15], '25' => [25], '40' => [40], '100' => [100], '200' => [200]];
    }

    #[DataProvider('offers')]
    public function test_a_delivery_counts_what_the_rules_allow(array $offer, int $accepted, ?string $reason): void
    {
        $this->assertSame(['accepted' => $accepted, 'reason' => $reason], ContractRules::accept(...$offer));
    }

    /** @return array<string, array{array<string, int>, int, string|null}> */
    public static function offers(): array
    {
        $offer = fn (int $delivered, int $playerCrates, int $crates) => [
            'goal' => 40, 'delivered' => $delivered, 'playerCrates' => $playerCrates, 'crates' => $crates,
        ];

        return [
            'all of a small delivery' => [$offer(0, 0, 5), 5, null],
            'at most half for one player' => [$offer(0, 0, 30), 20, 'share_limit'],
            'nothing past the share' => [$offer(20, 20, 1), 0, 'share_limit'],
            'no more than the room left' => [$offer(38, 0, 5), 2, 'goal_covered'],
            'a first crate on a covered goal' => [$offer(40, 0, 3), 1, 'goal_covered'],
            'no second crate on a covered goal' => [$offer(41, 1, 1), 0, 'goal_covered'],
        ];
    }
}
