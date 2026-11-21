<?php

namespace App\Enums\Enums;

/** Review state of a food alias: pending aliases are searchable but never drive an automatic match. */
enum AliasStatus: string
{
    case PENDING = 'pending';
    case APPROVED = 'approved';
    /** Tombstone of a rejected curated alias: kept so a re-import never resurrects it; never searched or matched. */
    case REJECTED = 'rejected';
}
