<?php

namespace App\Services\Payments\Gateway;

/** The provider may or may not have executed the request (timeout, dropped connection): never treat it as a refusal. */
class GatewayAmbiguousException extends GatewayException {}
