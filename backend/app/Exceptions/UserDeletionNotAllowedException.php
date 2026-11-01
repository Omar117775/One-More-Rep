<?php

namespace App\Exceptions;

use RuntimeException;

class UserDeletionNotAllowedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Users cannot be deleted; deactivate instead.');
    }
}
