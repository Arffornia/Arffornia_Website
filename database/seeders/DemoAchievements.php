<?php

namespace Database\Seeders;

use App\Achievements\AchievementCatalogue;
use App\Achievements\ScoreService;
use App\Models\UserAchievement;
use App\Services\HomeService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Badges for the demo and E2E players (spec 024): the starting catalogue, unlocks with spread-out dates, counter
 * progress and a showcase. Unlocks are written as already toasted and carry no reward, so a test server never
 * replays them. Run twice, it changes nothing.
 */
final class DemoAchievements
{
    /**
     * By player role (the E2E UUID): achievement id => [highest level, days ago]. The achievement board leads with
     * Silver, so the podium does not repeat another board's order; Hidden has the best score but stays out of rankings.
     */
    public const UNLOCKS = [
        '00000000000000000000000000000002' => [
            'liftoff' => [1, 40], 'field_trip' => [1, 40], 'going_up' => [1, 36], 'signed_delivered' => [1, 33], 'goal_getter' => [2, 9],
            'core_business' => [1, 12], 'some_assembly' => [1, 30], 'never_sleeps' => [2, 6], 'better_together' => [1, 35],
            'home_sweet_home' => [1, 34], 'creature_of_habit' => [1, 20], 'civic_duty' => [1, 28], 'unboxing' => [1, 31],
            'night_shift' => [1, 14], 'eat_cake' => [1, 3],
        ],
        '00000000000000000000000000000001' => [
            'liftoff' => [1, 45], 'going_up' => [1, 41], 'signed_delivered' => [1, 39], 'goal_getter' => [1, 25], 'core_business' => [1, 12],
            'trailblazer' => [1, 12], 'some_assembly' => [1, 29], 'creature_of_habit' => [1, 18], 'better_together' => [1, 44],
            'hot_feet' => [1, 20], 'globetrotter' => [1, 7],
        ],
        '00000000000000000000000000000003' => [
            'liftoff' => [1, 30], 'unboxing' => [1, 29], 'civic_duty' => [1, 27], 'better_together' => [1, 26], 'some_assembly' => [1, 8],
            'pumpkin_patrol_2026' => [1, 29], 'took_stairs' => [1, 5], 'access_denied' => [1, 4],
        ],
        '00000000000000000000000000000004' => [
            'liftoff' => [1, 60], 'champion' => [1, 10], 'clockwork' => [1, 15], 'creature_of_habit' => [1, 35], 'day_one' => [1, 60],
            'beta_tester' => [1, 50], 'staff' => [1, 60], 'voice_of_the_people' => [1, 10],
        ],
    ];

    /** Counter values toward the next level. */
    public const PROGRESS = [
        '00000000000000000000000000000002' => ['goal_getter' => 63, 'never_sleeps' => 23_480, 'access_denied' => 11],
        '00000000000000000000000000000001' => ['goal_getter' => 31, 'never_sleeps' => 640, 'regular' => 5_184_000],
        '00000000000000000000000000000003' => ['never_sleeps' => 212],
        '00000000000000000000000000000004' => ['voice_of_the_people' => 31],
    ];

    public const SHOWCASE = [
        '00000000000000000000000000000002' => ['eat_cake', 'core_business', 'never_sleeps'],
    ];

    /** @param array<string, int> $userIds E2E UUID => user id of the players present */
    public static function seed(array $userIds): void
    {
        $catalogue = app(AchievementCatalogue::class);
        $catalogue->seed(resource_path('achievements/catalogue.json'), 'seed');
        $catalogue->retireExpired();
        $now = Carbon::now();

        foreach (self::UNLOCKS as $role => $unlocks) {
            $userId = $userIds[$role] ?? null;
            if ($userId === null) {
                continue;
            }
            foreach ($unlocks as $name => [$top, $daysAgo]) {
                $doc = $catalogue->document('arffornia:' . $name);
                foreach ($doc->levels() as $level) {
                    if ($level['level'] > $top) {
                        break;
                    }
                    $at = $now->copy()->subDays($daysAgo + ($top - $level['level']) * 4)->setTime(19 + $level['level'], 7 * $level['level']);
                    DB::table('user_achievements')->insertOrIgnore([
                        'user_id' => $userId, 'achievement_id' => $doc->id(), 'level' => $level['level'], 'unlocked_at' => $at,
                        'source' => $doc->source() === 'game' ? UserAchievement::SOURCE_GAME : $doc->source(), 'notified_at' => $at,
                        'created_at' => $at, 'updated_at' => $at,
                    ]);
                }
            }
            foreach (self::PROGRESS[$role] ?? [] as $name => $value) {
                DB::table('achievement_progress')->updateOrInsert(['user_id' => $userId, 'achievement_id' => 'arffornia:' . $name], ['value' => $value, 'updated_at' => $now]);
            }
            foreach (self::SHOWCASE[$role] ?? [] as $slot => $name) {
                DB::table('user_badge_showcase')->updateOrInsert(['user_id' => $userId, 'slot' => $slot + 1], ['achievement_id' => 'arffornia:' . $name, 'level' => self::UNLOCKS[$role][$name][0]]);
            }
            app(ScoreService::class)->refresh($userId);
        }
        cache()->forget(HomeService::RANKINGS_CACHE_KEY);
    }
}
