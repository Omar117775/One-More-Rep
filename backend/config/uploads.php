<?php

/*
|--------------------------------------------------------------------------
| Uploads
|--------------------------------------------------------------------------
|
| A host with an ephemeral disk (Render free tier) loses uploaded files on every restart, so uploads can be switched
| off: exercise images and knowledge documents are then refused with 422 (existing files keep rendering, nothing is
| deleted). UPLOADS_ENABLED falls back to the older FILESYSTEM_PERSISTENT flag, so existing setups keep working.
*/

return [
    'enabled' => filter_var(env('UPLOADS_ENABLED', env('FILESYSTEM_PERSISTENT', true)), FILTER_VALIDATE_BOOLEAN),
];
