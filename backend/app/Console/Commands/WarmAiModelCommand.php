<?php

namespace App\Console\Commands;

use App\Services\AI\AiProviderFactory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Keeps the local Ollama chat model loaded (L6 / G24 cold model). POSTing /api/generate WITHOUT a prompt loads the
 * model into memory without generating anything, and `keep_alive` extends how long it stays. Does nothing (exit 0)
 * unless the provider is `ollama`. Failures log only the exception class; the URL, model and responses are never logged.
 */
class WarmAiModelCommand extends Command
{
    protected $signature = 'ai:warm-model';

    protected $description = 'Load the Ollama chat model into memory (no generation) so the first user request is not cold.';

    public function handle(AiProviderFactory $providers): int
    {
        if (strtolower(trim((string) config('ai.provider'))) !== 'ollama') {
            return self::SUCCESS;
        }

        // Same production guard as the chat provider: only a private/loopback/allow-listed host.
        $base = $providers->ollamaBaseUrl();

        if ($base === null) {
            return self::SUCCESS;
        }

        try {
            $response = Http::acceptJson()->asJson()->withoutRedirecting()->timeout(15)->connectTimeout(3)->post($base.'/api/generate', [
                'model' => (string) config('ai.ollama.model'),
                'keep_alive' => (string) config('ai.ollama.keep_alive', '5m'),
            ]);

            if (! $response->successful()) {
                Log::warning('AI model warm-up failed.', ['status' => $response->status()]);
            }
        } catch (Throwable $e) {
            Log::warning('AI model warm-up failed.', ['exception' => $e::class]);
        }

        return self::SUCCESS;
    }
}
