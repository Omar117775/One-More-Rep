<?php

namespace App\Services\AI\Providers;

/** Google Gemini through its OpenAI-compatible endpoint. Allowed only on the paid tier (enforced by AiProviderFactory). */
class GeminiProvider extends OpenAiCompatibleProvider
{
    public function name(): string
    {
        return 'gemini';
    }
}
