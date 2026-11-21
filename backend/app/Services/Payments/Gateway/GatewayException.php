<?php

namespace App\Services\Payments\Gateway;

use RuntimeException;

/** The gateway refused or could not be reached. The message never contains credentials or response bodies. */
class GatewayException extends RuntimeException {}
