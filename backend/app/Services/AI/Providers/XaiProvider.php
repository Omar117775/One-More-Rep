<?php

namespace App\Services\AI\Providers;

/**
 * xAI Grok (primary provider). OpenAI-compatible `/chat/completions` on https://api.x.ai/v1 with a bearer key;
 * `structured` uses response_format json_schema with strict mode like Groq. The key lives only in the server environment.
 */
class XaiProvider extends OpenAiCompatibleProvider
{
    public function name(): string
    {
        return 'xai';
    }

    protected function maxTokensKey(): string
    {
        return 'max_completion_tokens';
    }
}
