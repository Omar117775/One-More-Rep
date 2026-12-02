<?php

namespace App\Services\AI;

use App\Services\AI\Contracts\AiProvider;
use App\Services\AI\Providers\FallbackProvider;
use App\Services\AI\Providers\GeminiProvider;
use App\Services\AI\Providers\GroqProvider;
use App\Services\AI\Providers\NullProvider;
use App\Services\AI\Providers\XaiProvider;
use Illuminate\Support\Facades\Log;

/**
 * Resolves the configured provider at call time (wrapped in a FallbackProvider when `ai.fallback_provider` names a second,
 * usable provider). Anything unconfigured or unsafe resolves to NullProvider (AI
 * disabled, 503): no key, an unknown name, or Gemini without the explicit paid-tier flag (unpaid Gemini may use and
 * human-review content, see AI_PROVIDER_EVALUATION.md).
 */
class AiProviderFactory
{
    public function make(): AiProvider
    {
        $name = strtolower(trim((string) config('ai.provider')));

        if ($name === '') {
            return new NullProvider;
        }

        $primary = $this->build($name);
        if ($primary instanceof NullProvider) {
            return $primary;
        }

        $fallbackName = strtolower(trim((string) config('ai.fallback_provider')));
        if ($fallbackName === '' || $fallbackName === $name) {
            return $primary;
        }

        $secondary = $this->build($fallbackName);

        return $secondary instanceof NullProvider ? $primary : new FallbackProvider($primary, $secondary, new CircuitBreaker('primary:'.$name));
    }

    /** A single provider by name; NullProvider (AI disabled for it) when unconfigured or unsafe. */
    private function build(string $name): AiProvider
    {
        $timeout = (int) config('ai.timeout');
        $max = (int) config('ai.max_tokens');

        switch ($name) {
            case 'xai':
                $key = $this->key('ai.xai.key');

                return $key === null ? $this->disabled($name, 'missing key')
                    : new XaiProvider((string) config('ai.xai.base_url'), (string) config('ai.xai.model'), $key, $timeout, $max);

            case 'groq':
                $key = $this->key('ai.groq.key');

                return $key === null ? $this->disabled($name, 'missing key')
                    : new GroqProvider((string) config('ai.groq.base_url'), (string) config('ai.groq.model'), $key, $timeout, $max);

            case 'gemini':
                if (config('ai.gemini.paid_tier') !== true) {
                    return $this->disabled($name, 'paid tier flag not set');
                }
                $key = $this->key('ai.gemini.key');

                return $key === null ? $this->disabled($name, 'missing key')
                    : new GeminiProvider((string) config('ai.gemini.base_url'), (string) config('ai.gemini.model'), $key, $timeout, $max);

            default:
                return $this->disabled($name, 'unknown provider');
        }
    }

    public function available(): bool
    {
        return ! $this->make() instanceof NullProvider;
    }

    private function key(string $path): ?string
    {
        $key = config($path);

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    private function disabled(string $provider, string $reason): NullProvider
    {
        // Provider name and reason only: never the key. Once per process, not once per request.
        static $logged = [];

        if (isset($logged[$provider.'|'.$reason])) {
            return new NullProvider;
        }

        $logged[$provider.'|'.$reason] = true;
        Log::warning('Spartan AI disabled by configuration.', ['provider' => $provider, 'reason' => $reason]);

        return new NullProvider;
    }
}
