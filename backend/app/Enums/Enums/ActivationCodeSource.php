<?php

namespace App\Enums\Enums;

enum ActivationCodeSource: string
{
    case PAYMENT = 'payment';
    case ADMIN_ISSUE = 'admin_issue';
    /** Plan-based code from a generated batch; unowned until redeemed (docs/architecture/PLAN_CODES.md). */
    case BATCH = 'batch';
}
