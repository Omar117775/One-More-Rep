<?php

namespace App\Services\AI\Providers;

/**
 * Groq (default production provider). OpenAI-compatible; `structured` uses response_format json_schema with strict
 * mode. Documented limits: no streaming and no tool use together with structured outputs; strict mode needs every
 * property required, additionalProperties false and optional values as null unions (see Schemas).
 */
class GroqProvider extends OpenAiCompatibleProvider
{
    public function name(): string
    {
        return 'groq';
    }

    protected function maxTokensKey(): string
    {
        return 'max_completion_tokens';
    }
}
