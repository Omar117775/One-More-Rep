<?php

namespace Tests\Feature\Journeys;

use Carbon\CarbonImmutable;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTrainingData;
use Tests\Concerns\CreatesUsers;
use Tests\Concerns\JourneyHelpers;
use Tests\Feature\FeatureTestCase;

/** Base class of the M14 end-to-end API journeys (docs/qa/RELEASE_QA_PLAN.md). */
abstract class JourneyTestCase extends FeatureTestCase
{
    use CreatesPayments;
    use CreatesTrainingData;
    use CreatesUsers;
    use JourneyHelpers;

    protected function setUp(): void
    {
        parent::setUp();

        // Midday UTC keeps "2 hours ago" on the same business date.
        $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00:00', 'UTC'));
    }
}
