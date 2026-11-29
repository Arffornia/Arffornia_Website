<?php

namespace Tests\Feature;

use App\Models\Stage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ProfileStreakCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Stage::factory()->create();
        Carbon::setTestNow('2026-11-09 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function playerWithStreak(int $days, int $best): User
    {
        $user = User::factory()->create(['day_streak' => $days, 'best_streak' => $best]);
        $user->forceFill(['last_streak_date' => '2026-11-09'])->save();

        return $user;
    }

    public function test_the_profile_shows_the_streak_and_the_weeks_rewards(): void
    {
        config(['rewards.streak.as_keys' => true]);
        $user = $this->playerWithStreak(3, 12);

        $this->withUnencryptedCookie('locale', 'en')->get('/profile/' . $user->name)
            ->assertOk()
            ->assertSeeInOrder(['Streak', '3', 'days in a row', 'Best streak', '12', 'days'])
            ->assertSeeInOrder(['This week', 'data-day="1"', 'claimed', 'data-day="3"', 'Today', 'data-day="7"', '+ Vote crate'], false)
            ->assertSee('1 × Streak crate key, 1 × Vote crate key');
    }

    public function test_each_day_is_labelled_with_its_weekday_and_today_is_highlighted(): void
    {
        $user = $this->playerWithStreak(3, 3);

        $content = $this->withUnencryptedCookie('locale', 'en')->get('/profile/' . $user->name)->assertOk()->getContent();

        // Day 3 was claimed today, Monday 9 Nov 2026: day 1 was Saturday, day 4 is Tuesday.
        $this->assertMatchesRegularExpression('/class="profile-day profile-day--done profile-day--today" data-day="3"/', $content);
        $this->assertMatchesRegularExpression('/class="profile-day" data-day="4"/', $content);
        $this->assertMatchesRegularExpression('/data-day="1".*?profile-day__name">Sat</s', $content);
        $this->assertMatchesRegularExpression('/data-day="4".*?profile-day__name">Tue</s', $content);
    }

    public function test_the_week_is_translated_in_french(): void
    {
        config(['rewards.streak.as_keys' => false]);
        $user = $this->playerWithStreak(1, 1);

        $this->withUnencryptedCookie('locale', 'fr')->get('/profile/' . $user->name)
            ->assertOk()
            ->assertSee('Cette semaine')
            ->assertSee('jour d’affilée')
            ->assertSee('1 lucky box');
    }
}
