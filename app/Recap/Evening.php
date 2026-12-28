<?php

namespace App\Recap;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use InvalidArgumentException;

/** The hours a journal tells, a day at most. Built from wall time, kept in UTC like the database. */
final readonly class Evening
{
    private const FORMATS = ['Y-m-d H:i', 'Y-m-d\TH:i'];

    private const MAX_HOURS = 24;

    private function __construct(public CarbonImmutable $from, public CarbonImmutable $to) {}

    /**
     * Without a start, last evening. Without an end, the usual hour after the start.
     *
     * @throws InvalidArgumentException with a message for the admin
     */
    public static function of(?string $from, ?string $to): self
    {
        $start = $from === null ? self::at(CarbonImmutable::now(self::zone())->subDay(), config('recap.evening.starts_at')) : self::parse($from);
        $end = $to === null ? self::at($start, config('recap.evening.ends_at')) : self::parse($to);
        if ($to === null && $end->lte($start)) {
            $end = $end->addDay();
        }
        if ($end->lte($start) || $end->gt($start->addHours(self::MAX_HOURS))) {
            throw new InvalidArgumentException(__('journal.invalid_length', ['hours' => self::MAX_HOURS]));
        }

        return new self($start->utc(), $end->utc());
    }

    public static function local(CarbonImmutable $instant): CarbonImmutable
    {
        return $instant->setTimezone(self::zone());
    }

    private static function parse(string $wallTime): CarbonImmutable
    {
        foreach (self::FORMATS as $format) {
            try {
                $instant = CarbonImmutable::createFromFormat('!'.$format, $wallTime, self::zone());
            } catch (InvalidFormatException) {
                continue;
            }
            if ($instant !== null && $instant->format($format) === $wallTime) {
                return $instant;
            }
        }

        throw new InvalidArgumentException(__('journal.invalid_time'));
    }

    private static function at(CarbonImmutable $day, string $time): CarbonImmutable
    {
        return $day->setTimeFromTimeString($time);
    }

    private static function zone(): string
    {
        return config('recap.evening.timezone');
    }
}
