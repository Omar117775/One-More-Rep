<?php

namespace App\Support;

/** Whether this server accepts file uploads (exercise images, knowledge documents). Reads config only. */
final class Uploads
{
    public static function enabled(): bool
    {
        return (bool) config('uploads.enabled', true);
    }
}
