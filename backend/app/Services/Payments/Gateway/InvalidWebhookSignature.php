<?php

namespace App\Services\Payments\Gateway;

use RuntimeException;

class InvalidWebhookSignature extends RuntimeException {}
