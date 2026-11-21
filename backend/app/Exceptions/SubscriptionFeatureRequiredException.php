<?php

namespace App\Exceptions;

/** 403 subscription_feature_required: the current subscription does not include `workout` or `nutrition`. */
class SubscriptionFeatureRequiredException extends ApiException
{
    public const CODE = 'subscription_feature_required';

    public function __construct(public readonly string $feature)
    {
        parent::__construct(403, "Your subscription plan does not include the {$feature} feature.", self::CODE, ['feature' => $feature]);
    }
}
