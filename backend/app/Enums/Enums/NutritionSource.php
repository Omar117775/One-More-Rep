<?php

namespace App\Enums\Enums;

/** Who authored a nutrition plan. `ai` is created only by PlanAdoptionService (owner decision 2026-11-04); clients can never send it. */
enum NutritionSource: string
{
    case COACH = 'coach';
    case TRAINEE = 'trainee';
    case AI = 'ai';
}
