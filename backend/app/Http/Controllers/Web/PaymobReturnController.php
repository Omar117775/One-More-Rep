<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Where Paymob sends the browser after checkout. Strictly read-only and public: it never reads or changes a payment
 * and never activates anything (a redirect is not proof of payment; only the signed webhook is). The query string is
 * ignored entirely, so the page can reveal nothing about any payment or user; the app shows the real status.
 */
class PaymobReturnController extends Controller
{
    public function __invoke(): View
    {
        return view('payments.paymob-return');
    }
}
