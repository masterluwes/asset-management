<?php

namespace App\Http\Middleware;

use App\Helpers\SecurityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * HAMS (TI2-186): an address that keeps getting "not found" or "no access" is probing, so slow it down
 * and write it to the security log once.
 *
 * shortcut: counts per address, not per account, so people behind one hotel router share the allowance;
 * key by user as well if a property ever reports being blocked by someone else's mistakes.
 */
class ThrottleRefusedRequests
{
    public const LIMIT = 30;

    public const WINDOW_SECONDS = 600;

    public function handle(Request $request, Closure $next): Response
    {
        $key = 'refused:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::LIMIT)) {
            throw new TooManyRequestsHttpException(RateLimiter::availableIn($key));
        }

        $response = $next($request);

        // A page's missing image or font is not someone probing.
        $isPageRequest = ! in_array($request->header('Sec-Fetch-Dest'), ['image', 'script', 'style', 'font'], true);

        if ($isPageRequest && in_array($response->getStatusCode(), [403, 404], true)) {
            RateLimiter::hit($key, self::WINDOW_SECONDS);

            if (RateLimiter::attempts($key) === self::LIMIT) {
                SecurityLog::repeatedRefusals($request, self::LIMIT, self::WINDOW_SECONDS);
            }
        }

        return $response;
    }
}
