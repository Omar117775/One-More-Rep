<?php

namespace App\Services\AI\Contracts;

use App\Services\AI\AiResult;

/**
 * A chat-completion backend. Implementations never log or return credentials, send only the messages they are given
 * and surface failures as AiUnavailableException / AiProviderException / AiInvalidOutputException.
 */
interface AiProvider
{
    /** Stable provider name: groq | gemini | ollama | none. */
    public function name(): string;

    /**
     * Free-text completion.
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $options  max_tokens, temperature
     */
    public function chat(array $messages, array $options = []): AiResult;

    /**
     * Completion constrained to a JSON schema; the result carries the decoded JSON in `data`.
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $jsonSchema  strict-mode compatible (all properties required, additionalProperties false)
     * @param  array<string, mixed>  $options  schema_name, max_tokens, temperature
     */
    public function structured(array $messages, array $jsonSchema, array $options = []): AiResult;
}
