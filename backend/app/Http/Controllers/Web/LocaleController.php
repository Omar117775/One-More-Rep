<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetWebLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class LocaleController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        // Return to the previous page only when it is on this exact scheme + host + port (a prefix test would accept
        // https://host.attacker.example); otherwise the site root. Never a client-supplied foreign URL, including on
        // a validation failure (the framework default would redirect to the raw Referer).
        $previous = url()->previous();
        $target = $this->isSameOrigin($previous, $request) ? $previous : url('/');

        $validator = Validator::make($request->all(), [
            'locale' => ['required', 'string', 'in:'.implode(',', SetWebLocale::SUPPORTED)],
        ]);
        if ($validator->fails()) {
            return redirect()->to($target)->withErrors($validator);
        }

        $cookie = cookie(
            SetWebLocale::COOKIE,
            $validator->validated()['locale'],
            60 * 24 * 365,
            '/',
            null,
            (bool) (config('session.secure') ?? $request->isSecure()),
            true,
            false,
            'lax',
        );

        return redirect()->to($target)->withCookie($cookie);
    }

    private function isSameOrigin(string $url, Request $request): bool
    {
        // Browsers read "\" as "/" while parse_url does not (https://evil.example\@app-host/ would pass): reject both
        // backslashes and user-info outright.
        if (str_contains($url, '\\')) {
            return false;
        }
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $port = $parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80);

        return strtolower($parts['scheme']) === $request->getScheme()
            && strtolower($parts['host']) === strtolower($request->getHost())
            && (int) $port === (int) $request->getPort();
    }
}
