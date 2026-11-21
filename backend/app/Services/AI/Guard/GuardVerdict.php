<?php

namespace App\Services\AI\Guard;

/** Outcome of the DomainGuard. `refusal` is null (allowed), 'out_of_scope' (exact product sentence) or 'safety' (redirect to a professional). */
final class GuardVerdict
{
    public function __construct(
        public readonly ?string $refusal,
        public readonly string $reason,
        public readonly string $language,
        public readonly ?string $category = null,
        public readonly int $tokens = 0,
        public readonly ?string $model = null,
    ) {}

    public function allowed(): bool
    {
        return $this->refusal === null;
    }

    public function message(): string
    {
        return $this->refusal === 'safety' ? Refusals::safety($this->language) : Refusals::outOfScope($this->language);
    }
}
