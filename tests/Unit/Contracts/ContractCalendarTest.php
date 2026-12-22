<?php

namespace Tests\Unit\Contracts;

use App\Contracts\ContractCalendar;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContractCalendarTest extends TestCase
{
    private static function utc(string $time): Carbon
    {
        return Carbon::parse($time, 'UTC');
    }

    #[DataProvider('openings')]
    public function test_the_opening_is_monday_18_00_in_paris(string $now, string $latest, string $next): void
    {
        $this->assertSame($latest, ContractCalendar::opening(self::utc($now))->toDateTimeString());
        $this->assertSame($next, ContractCalendar::nextOpening(self::utc($now))->toDateTimeString());
    }

    /** @return array<string, array{string, string, string}> */
    public static function openings(): array
    {
        return [
            'one second before' => ['2026-12-14 16:59:59', '2026-12-07 17:00:00', '2026-12-14 17:00:00'],
            'on time' => ['2026-12-14 17:00:00', '2026-12-14 17:00:00', '2026-12-21 17:00:00'],
            'Sunday 23:30 UTC is Monday in Paris' => ['2026-12-13 23:30:00', '2026-12-07 17:00:00', '2026-12-14 17:00:00'],
            // Clocks go forward on 2027-03-28 and back on 2027-10-31.
            'across the spring change' => ['2027-03-25 12:00:00', '2027-03-22 17:00:00', '2027-03-29 16:00:00'],
            'across the autumn change' => ['2027-10-28 12:00:00', '2027-10-25 16:00:00', '2027-11-01 17:00:00'],
            'across the new year' => ['2026-12-31 12:00:00', '2026-12-28 17:00:00', '2027-01-04 17:00:00'],
        ];
    }

    public function test_there_is_one_lift_per_evening_on_both_sides_of_a_clock_change(): void
    {
        $spring = ContractCalendar::liftsBetween(self::utc('2027-03-26 19:00:00'), self::utc('2027-03-29 18:00:00'));
        $autumn = ContractCalendar::liftsBetween(self::utc('2027-10-29 18:00:00'), self::utc('2027-11-01 19:00:00'));

        $this->assertSame(['2027-03-27', '2027-03-28', '2027-03-29'], $spring);
        $this->assertSame(['2027-10-30', '2027-10-31', '2027-11-01'], $autumn);
        $this->assertSame('2027-03-28 18:00:00', ContractCalendar::lift('2027-03-28')->toDateTimeString());
        $this->assertSame('2027-10-31 19:00:00', ContractCalendar::lift('2027-10-31')->toDateTimeString());
    }

    #[DataProvider('shareLimits')]
    public function test_the_share_limit_ends_on_a_thursday_at_least_two_days_later(string $openedAt, string $until): void
    {
        $this->assertSame($until, ContractCalendar::shareUntil(self::utc($openedAt))->toDateTimeString());
    }

    /** @return array<string, array{string, string}> */
    public static function shareLimits(): array
    {
        return [
            'a Monday opening' => ['2026-12-14 17:00:00', '2026-12-17 19:00:00'],
            'opened by hand on Wednesday' => ['2026-12-16 12:00:00', '2026-12-24 19:00:00'],
        ];
    }
}
