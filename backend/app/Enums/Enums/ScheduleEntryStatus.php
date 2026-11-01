<?php

namespace App\Enums\Enums;

enum ScheduleEntryStatus: string
{
    case SCHEDULED = 'scheduled';
    case COMPLETED = 'completed';
    case REST_DAY = 'rest_day';
    case MISSED = 'missed';
    case CANCELED = 'canceled';
}
