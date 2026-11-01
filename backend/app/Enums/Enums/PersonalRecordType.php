<?php

namespace App\Enums\Enums;

enum PersonalRecordType: string
{
    case MAX_WEIGHT = 'max_weight';
    case ESTIMATED_1RM = 'estimated_1rm';
    case MAX_BODYWEIGHT_REPS = 'max_bodyweight_reps';
}
