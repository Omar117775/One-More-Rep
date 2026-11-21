<?php

namespace App\Enums\Enums;

/** A coaching service a coach may hold for one relationship. Neither ever implies the other. */
enum CoachService: string
{
    case WORKOUT = 'workout';
    case NUTRITION = 'nutrition';
}
