<?php

namespace Tests\Unit;

use App\Enums\Enums\SubscriptionDurationUnit;
use App\Support\Subscriptions\DurationCalculator;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Tests\TestCase;

class DurationCalculatorTest extends TestCase
{
    private function end(string $start, string $unit, int $value, string $tz = 'UTC'): string
    {
        return (new DurationCalculator)
            ->endsAt(CarbonImmutable::parse($start, 'UTC'), $unit, $value, $tz)
            ->format('Y-m-d H:i:s T');
    }

    public function test_days_are_calendar_days(): void
    {
        $this->assertSame('2026-02-10 08:00:00 UTC', $this->end('2026-01-11 08:00:00', 'days', 30));
        $this->assertSame('2027-01-01 00:00:00 UTC', $this->end('2026-01-01 00:00:00', 'days', 365));
        $this->assertSame('2028-01-01 00:00:00 UTC', $this->end('2027-01-01 00:00:00', 'days', 365));
    }

    public function test_months_do_not_overflow_at_month_ends(): void
    {
        $this->assertSame('2026-02-28 10:00:00 UTC', $this->end('2026-01-31 10:00:00', 'months', 1));
        $this->assertSame('2028-02-29 10:00:00 UTC', $this->end('2028-01-31 10:00:00', 'months', 1), 'leap year');
        $this->assertSame('2026-09-30 10:00:00 UTC', $this->end('2026-08-31 10:00:00', 'months', 1));
        $this->assertSame('2026-11-30 10:00:00 UTC', $this->end('2026-08-31 10:00:00', 'months', 3));
        $this->assertSame('2027-01-31 10:00:00 UTC', $this->end('2026-07-31 10:00:00', 'months', 6));
        $this->assertSame('2027-02-28 10:00:00 UTC', $this->end('2026-02-28 10:00:00', 'months', 12));
    }

    public function test_years_do_not_overflow_on_leap_day(): void
    {
        $this->assertSame('2029-02-28 06:00:00 UTC', $this->end('2028-02-29 06:00:00', 'years', 1));
        $this->assertSame('2032-02-29 06:00:00 UTC', $this->end('2028-02-29 06:00:00', 'years', 4));
        $this->assertSame('2027-03-15 06:00:00 UTC', $this->end('2026-03-15 06:00:00', 'years', 1));
    }

    public function test_calendar_math_runs_in_the_user_timezone_then_converts_to_utc(): void
    {
        // 2026-01-31 22:30 UTC is 2026-02-01 00:30 in Cairo (UTC+2). One month later is
        // 2026-03-01 00:30 Cairo = 2026-02-28 22:30 UTC (UTC-only math would give 2026-02-28 22:30 too,
        // so also check a case where the local month end differs from the UTC one).
        $this->assertSame('2026-02-28 22:30:00 UTC', $this->end('2026-01-31 22:30:00', 'months', 1, 'Africa/Cairo'));
        // 2026-01-30 23:00 UTC is 2026-01-31 01:00 Cairo; +1 month (local) = Feb 28 01:00 Cairo = Feb 27 23:00 UTC.
        $this->assertSame('2026-02-27 23:00:00 UTC', $this->end('2026-01-30 23:00:00', 'months', 1, 'Africa/Cairo'));
        // In UTC the same instant would end on Feb 28 23:00 UTC.
        $this->assertSame('2026-02-28 23:00:00 UTC', $this->end('2026-01-30 23:00:00', 'months', 1, 'UTC'));
    }

    public function test_days_keep_local_wall_clock_across_a_dst_change(): void
    {
        // 2026-03-07 15:00 UTC = 10:00 EST; +1 calendar day is 10:00 EDT on Mar 8 = 14:00 UTC.
        $this->assertSame('2026-03-08 14:00:00 UTC', $this->end('2026-03-07 15:00:00', 'days', 1, 'America/New_York'));
    }

    public function test_non_positive_values_are_rejected(): void
    {
        foreach ([0, -1, -30] as $value) {
            try {
                $this->end('2026-01-01 00:00:00', 'days', $value);
                $this->fail("Value {$value} should be rejected");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_values_above_the_unit_maximum_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new DurationCalculator)->endsAt(CarbonImmutable::now(), SubscriptionDurationUnit::YEARS, 11, 'UTC');
    }

    public function test_unknown_timezone_falls_back_to_the_configured_default(): void
    {
        config(['app.default_user_timezone' => 'Africa/Cairo']);

        $this->assertSame('Africa/Cairo', (new DurationCalculator)->validTimezone('Not/AZone'));
        $this->assertSame('Africa/Cairo', (new DurationCalculator)->validTimezone(null));
        $this->assertSame('Europe/Berlin', (new DurationCalculator)->validTimezone('Europe/Berlin'));
    }
}
