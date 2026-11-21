<?php

namespace App\Services\AI;

use App\Services\AI\Contracts\AiProvider;
use App\Services\AI\Providers\GeminiProvider;
use App\Services\AI\Providers\GroqProvider;
use App\Services\AI\Providers\NullProvider;
use App\Services\AI\Providers\OllamaProvider;
use Illuminate\Support\Facades\Log;

/**
 * Resolves the configured provider at call time. Anything unconfigured or unsafe resolves to NullProvider (AI
 * disabled, 503): no key, an unknown name, or Gemini without the explicit paid-tier flag (unpaid Gemini may use and
 * human-review content, see AI_PROVIDER_EVALUATION.md).
 */
class AiProviderFactory
{
    public function make(): AiProvider
    {
        $name = strtolower(trim((string) config('ai.provider')));
        $timeout = (int) config('ai.timeout');
        $max = (int) config('ai.max_tokens');

        switch ($name) {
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

            case 'ollama':
                if (app()->isProduction() && ! $this->isPrivateOllamaUrl((string) config('ai.ollama.base_url'))) {
                    return $this->disabled($name, 'ollama base url must be a private or loopback host in production');
                }

                return new OllamaProvider(rtrim((string) config('ai.ollama.base_url'), '/').'/v1', (string) config('ai.ollama.model'), null, (int) config('ai.ollama.timeout', $timeout), $max);

            case '':
                return new NullProvider;

            default:
                return $this->disabled($name, 'unknown provider');
        }
    }

    /**
     * The Ollama base URL for non-chat callers (embeddings), or null when it must not be used: in production only a
     * private/loopback/allow-listed host is accepted, exactly like the chat provider.
     */
    public function ollamaBaseUrl(): ?string
    {
        $url = rtrim((string) config('ai.ollama.base_url'), '/');

        if ($url === '' || (app()->isProduction() && ! $this->isPrivateOllamaUrl($url))) {
            return null;
        }

        return $url;
    }

    public function available(): bool
    {
        return ! $this->make() instanceof NullProvider;
    }

    /**
     * Ollama has no authentication, so in production it may only be reached on a private network: a loopback or
     * private/unique-local IP literal, or a hostname the owner explicitly listed. Public IPs and unlisted names fail.
     * Hostnames are not resolved here (DNS answers can change); listing them is a deliberate owner decision.
     */
    private function isPrivateOllamaUrl(string $url): bool
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        // Hostnames are case-insensitive and may carry a trailing root dot ("Ollama.", "localhost.").
        $host = rtrim(strtolower(trim((string) ($parts['host'] ?? ''), '[]')), '.');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $allowed = array_map(fn ($h) => rtrim(strtolower(trim((string) $h)), '.'), (array) config('ai.ollama.allowed_hosts', []));
        if (in_array($host, $allowed, true)) {
            return true;
        }

        if ($host === 'localhost') {
            return true;
        }

        return filter_var($host, FILTER_VALIDATE_IP) !== false && $this->isPrivateIp($host);
    }

    /**
     * Loopback, RFC 1918, unique-local (fc00::/7) or link-local. IPv6 forms that embed or translate an IPv4 address
     * (IPv4-mapped ::ffff:0:0/96, IPv4-compatible ::/96, NAT64 64:ff9b::/96 and 64:ff9b:1::/48, 6to4 2002::/16,
     * Teredo 2001::/32) are judged by the embedded IPv4 or rejected, because PHP's "reserved" flag would wrongly
     * treat them as private (e.g. ::ffff:8.8.8.8).
     */
    private function isPrivateIp(string $ip): bool
    {
        $bin = inet_pton($ip);
        if ($bin === false) {
            return false;
        }

        if (strlen($bin) === 16) {
            $hex = bin2hex($bin);
            if ($hex === str_repeat('0', 31).'1') {
                return true; // ::1
            }
            if ($hex === str_repeat('0', 32)) {
                return false; // ::
            }
            // IPv4-mapped (::ffff:a.b.c.d) and IPv4-compatible (::a.b.c.d): judge the embedded IPv4 address.
            if (str_starts_with($hex, str_repeat('0', 20).'ffff') || str_starts_with($hex, str_repeat('0', 24))) {
                return $this->isPrivateIp((string) inet_ntop(substr($bin, 12)));
            }
            // NAT64 (64:ff9b::/96, 64:ff9b:1::/48), 6to4 (2002::/16) and Teredo (2001::/32) reach IPv4 hosts: refused.
            if (str_starts_with($hex, '0064ff9b') || str_starts_with($hex, '2002') || str_starts_with($hex, '20010000')) {
                return false;
            }
            $first = ord($bin[0]);
            $second = ord($bin[1]);

            return ($first & 0xFE) === 0xFC || ($first === 0xFE && ($second & 0xC0) === 0x80); // fc00::/7, fe80::/10
        }

        if ($ip === '0.0.0.0' || str_starts_with($ip, '0.')) {
            return false;
        }
        if (str_starts_with($ip, '127.') || str_starts_with($ip, '169.254.')) {
            return true;
        }

        // RFC 1918 private ranges only; any other IPv4 (public or special-purpose) is refused.
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE) === false;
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
