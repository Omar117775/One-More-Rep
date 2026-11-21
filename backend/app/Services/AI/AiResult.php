<?php

namespace App\Services\AI;

/** Provider-neutral completion result. `data` is set only for structured calls. */
final class AiResult
{
    /**
     * @param  array{prompt_tokens: int, completion_tokens: int, total_tokens: int}  $usage
     */
    public function __construct(
        public readonly string $content,
        public readonly ?array $data,
        public readonly array $usage,
        public readonly ?string $model,
        public readonly ?string $finishReason,
    ) {}

    public function totalTokens(): int
    {
        return (int) ($this->usage['total_tokens'] ?? 0);
    }
}
