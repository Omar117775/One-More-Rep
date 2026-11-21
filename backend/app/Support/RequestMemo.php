<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Request-scoped memoisation (Q-H1) for access checks that nested resources and middleware repeat.
 *
 * Active only between EnableRequestMemo::handle() and terminate() of one HTTP request, so values never leak
 * across requests, queue jobs, console commands or direct service calls in tests. Writers call flush() with the key
 * prefix they invalidate (subscriptions: "sub:", coach service access: "coach-access:").
 */
final class RequestMemo
{
    private const ATTRIBUTE = '_request_memo';

    private const ACTIVE = '_request_memo_active';

    private const BASELINE = '_request_memo_tx_level';

    public static function activate(Request $request): void
    {
        $request->attributes->set(self::ACTIVE, true);
        $request->attributes->set(self::BASELINE, DB::transactionLevel());
        $request->attributes->set(self::ATTRIBUTE, []);
    }

    public static function deactivate(Request $request): void
    {
        $request->attributes->set(self::ACTIVE, false);
        $request->attributes->remove(self::ATTRIBUTE);
    }

    public static function remember(string $key, Closure $compute): mixed
    {
        $request = self::request();

        if ($request === null) {
            return $compute();
        }

        $store = $request->attributes->get(self::ATTRIBUTE, []);

        if (array_key_exists($key, $store)) {
            return $store[$key];
        }

        $value = $compute();

        // Never keep a value read inside a transaction opened after the request started: it may be a
        // write's uncommitted state that is later rolled back.
        if (DB::transactionLevel() > $request->attributes->get(self::BASELINE, 0)) {
            return $value;
        }

        // Re-read: $compute may have flushed or filled the store.
        $store = $request->attributes->get(self::ATTRIBUTE, []);
        $store[$key] = $value;
        $request->attributes->set(self::ATTRIBUTE, $store);

        return $value;
    }

    /**
     * For write sites: drop the keys now and again once the surrounding transaction commits. (A rollback needs no
     * flush: reads inside the transaction are never stored, see remember().)
     */
    public static function flushAfterWrite(string $prefix): void
    {
        self::flush($prefix);

        DB::afterCommit(fn () => self::flush($prefix));
    }

    public static function flush(string $prefix): void
    {
        $request = self::request();

        if ($request === null) {
            return;
        }

        $store = $request->attributes->get(self::ATTRIBUTE, []);

        foreach (array_keys($store) as $key) {
            if (str_starts_with($key, $prefix)) {
                unset($store[$key]);
            }
        }

        $request->attributes->set(self::ATTRIBUTE, $store);
    }

    private static function request(): ?Request
    {
        if (! app()->bound('request')) {
            return null;
        }

        $request = app('request');

        return $request instanceof Request && $request->attributes->get(self::ACTIVE, false) === true ? $request : null;
    }
}
