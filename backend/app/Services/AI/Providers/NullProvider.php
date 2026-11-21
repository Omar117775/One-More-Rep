<?php

namespace App\Services\AI\Providers;

use App\Exceptions\AI\AiUnavailableException;
use App\Services\AI\AiResult;
use App\Services\AI\Contracts\AiProvider;

/** No provider configured: every call is unavailable. Nothing is ever faked. */
class NullProvider implements AiProvider
{
    public function name(): string
    {
        return 'none';
    }

    public function chat(array $messages, array $options = []): AiResult
    {
        throw new AiUnavailableException;
    }

    public function structured(array $messages, array $jsonSchema, array $options = []): AiResult
    {
        throw new AiUnavailableException;
    }
}
