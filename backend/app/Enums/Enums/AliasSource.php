<?php

namespace App\Enums\Enums;

/** Where a food alias came from. */
enum AliasSource: string
{
    case ADMIN = 'admin';
    case CURATED_LIST = 'curated_list';
}
