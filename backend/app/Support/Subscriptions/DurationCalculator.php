<?php

namespace App\Support\Subscriptions;

use App\Enums\Enums\SubscriptionDurationUnit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

/**
 * Calendar-aware subscription end dates (PRODUCT_DECISIONS_R1 #8).
 *
 * Rule: the start instant is converted to the account holder's IANA timezone, the duration is added
 * as calendar units in that timezone, and the result is stored in UTC.
 *  - days:   +N calendar days (a day across a DST change keeps the same local wall-clock time)
 *  - months: +N months with NO overflow (Jan 31 + 1 month = Feb 28, or Feb 29 in a leap year)
 *  - years:  +N years with NO overflow (Feb 29 + 1 year = Feb 28)
 * The local wall-clock time of the start is preserved. A value of zero or less is rejected.
 */
class DurationCalculator
{
    public function endsAt(
        CarbonInterface $startsAt,
        SubscriptionDurationUnit|string $unit,
        int $value,
        string $timezone,
    ): CarbonImmutable {
        if ($value <= 0) {
            throw new InvalidArgumentException('Duration value must be greater than zero.');
        }

        $unit = $unit instanceof SubscriptionDurationUnit ? $unit : SubscriptionDurationUnit::from($unit);

        if ($value > $unit->maxValue()) {
            throw new InvalidArgumentException("Duration value must not exceed {$unit->maxValue()} {$unit->value}.");
        }

        $local = CarbonImmutable::instance($startsAt)->setTimezone($this->validTimezone($timezone));

        $end = match ($unit) {
            SubscriptionDurationUnit::DAYS => $local->addDays($value),
            SubscriptionDurationUnit::MONTHS => $local->addMonthsNoOverflow($value),
            SubscriptionDurationUnit::YEARS => $local->addYearsNoOverflow($value),
        };

        return $end->utc();
    }

    /** Falls back to the configured default when the zone is empty or unknown. */
    public function validTimezone(?string $timezone): string
    {
        $default = (string) config('app.default_user_timezone', 'Africa/Cairo');

        if ($timezone === null || $timezone === '') {
            return $default;
        }

        try {
            new DateTimeZone($timezone);
        } catch (Throwable) {
            return $default;
        }

        return $timezone;
    }
}
