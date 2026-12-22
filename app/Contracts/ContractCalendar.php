<?php

namespace App\Contracts;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Mondays and evenings of the orbital contract, in Paris wall time: 20:00 stays 20:00 on both sides of a clock change.
 * Every instant returned is in UTC, as the database stores it.
 */
final class ContractCalendar
{
    /** The latest opening instant at or before $now. */
    public static function opening(CarbonInterface $now): CarbonImmutable
    {
        $local = self::local($now);
        $monday = self::at($local->startOfWeek(CarbonInterface::MONDAY), 'opens_at');

        return ($monday->gt($local) ? self::at($local->startOfWeek(CarbonInterface::MONDAY)->subWeek(), 'opens_at') : $monday)->utc();
    }

    public static function nextOpening(CarbonInterface $now): CarbonImmutable
    {
        $monday = self::local(self::opening($now))->startOfDay()->addWeek();

        return self::at($monday, 'opens_at')->utc();
    }

    /** The Monday (local date) an opening instant belongs to. */
    public static function week(CarbonInterface $opening): string
    {
        return self::local($opening)->toDateString();
    }

    /** The lift of a local date. */
    public static function lift(string $date): CarbonImmutable
    {
        return self::at(CarbonImmutable::parse($date, self::zone()), 'lifts_at')->utc();
    }

    /**
     * Local dates whose lift falls in ($after, $until], oldest first.
     *
     * @return list<string>
     */
    public static function liftsBetween(CarbonInterface $after, CarbonInterface $until): array
    {
        $dates = [];
        for ($day = self::local($after)->startOfDay(); $day->lte($until); $day = $day->addDay()) {
            $lift = self::at($day, 'lifts_at');
            if ($lift->gt($after) && $lift->lte($until)) {
                $dates[] = $day->toDateString();
            }
        }

        return $dates;
    }

    public static function nextLift(CarbonInterface $now): CarbonImmutable
    {
        $today = self::local($now)->startOfDay();
        $lift = self::at($today, 'lifts_at');

        return ($lift->gt($now) ? $lift : self::at($today->addDay(), 'lifts_at'))->utc();
    }

    /**
     * When the share limit ends: Thursday's lift. A contract opened by hand late in the week keeps the limit for at
     * least two days, so a full warehouse does not finish it on the spot.
     */
    public static function shareUntil(CarbonInterface $openedAt): CarbonImmutable
    {
        $day = self::local($openedAt)->startOfDay();
        while (! $day->isThursday() || self::at($day, 'lifts_at')->lt($openedAt->copy()->addHours(48))) {
            $day = $day->addDay();
        }

        return self::at($day, 'lifts_at')->utc();
    }

    private static function at(CarbonImmutable $day, string $setting): CarbonImmutable
    {
        return $day->setTimeFromTimeString((string) config("contracts.{$setting}"));
    }

    private static function local(CarbonInterface $instant): CarbonImmutable
    {
        return CarbonImmutable::instance($instant)->setTimezone(self::zone());
    }

    private static function zone(): string
    {
        return (string) config('contracts.timezone');
    }
}
