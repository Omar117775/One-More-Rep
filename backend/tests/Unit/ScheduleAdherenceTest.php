<?php

namespace Tests\Unit;

use App\Services\Training\ScheduleService;
use PHPUnit\Framework\TestCase;

class ScheduleAdherenceTest extends TestCase
{
    public function test_percent_is_completed_over_resolved_entries(): void
    {
        $result = ScheduleService::adherenceFromCounts(['completed' => '6', 'missed' => 2, 'scheduled' => 4]);

        $this->assertSame(['completed' => 6, 'missed' => 2, 'scheduled' => 4, 'percent' => 75], $result);
    }

    public function test_percent_is_null_when_nothing_is_resolved(): void
    {
        $result = ScheduleService::adherenceFromCounts(['scheduled' => 3]);

        $this->assertNull($result['percent']);
        $this->assertSame(3, $result['scheduled']);
        $this->assertSame(0, $result['completed']);
    }

    public function test_rounding_and_extremes(): void
    {
        $this->assertSame(67, ScheduleService::adherenceFromCounts(['completed' => 2, 'missed' => 1])['percent']);
        $this->assertSame(100, ScheduleService::adherenceFromCounts(['completed' => 5])['percent']);
        $this->assertSame(0, ScheduleService::adherenceFromCounts(['missed' => 5])['percent']);
        $this->assertNull(ScheduleService::adherenceFromCounts([])['percent']);
    }
}
