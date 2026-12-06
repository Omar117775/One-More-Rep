<?php

namespace App\Enums\Enums;

enum AuthCodePurpose: string
{
    case EMAIL_VERIFICATION = 'email_verification';
    case PASSWORD_RESET = 'password_reset';
}
