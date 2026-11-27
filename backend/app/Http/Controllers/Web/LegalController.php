<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/** Public privacy policy and terms (store listings). Static content; the locale comes from SetWebLocale (ar|en). */
class LegalController extends Controller
{
    public const LAST_UPDATED = '2026-11-27';

    public function privacy(): View
    {
        return $this->page('privacy');
    }

    public function terms(): View
    {
        return $this->page('terms');
    }

    private function page(string $name): View
    {
        $locale = app()->getLocale() === 'ar' ? 'ar' : 'en';

        return view("legal.{$name}", [
            'body' => "legal.{$name}-{$locale}",
            'lastUpdated' => self::LAST_UPDATED,
            'supportEmail' => trim((string) config('app.support_email')),
        ]);
    }
}
