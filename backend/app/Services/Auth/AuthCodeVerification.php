<?php

namespace App\Services\Auth;

enum AuthCodeVerification: string
{
    case Valid = 'valid';
    case Invalid = 'invalid';
    case Expired = 'expired';
    case TooManyAttempts = 'too_many_attempts';
}
