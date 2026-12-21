<?php

namespace App\Http\Middleware;

use App\Helpers\SecurityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * HAMS (TI2-186): someone who keeps getting "not found" or "no access" is probing, so write it to the
 * security log once and slow down guests.
 *
 * Runs twice: globally as "count" (so unknown URLs count too) and in the web group as "block", where the
 * session tells us who is signed in. Signed-in people are counted by account and never blocked, so one
 * guest behind a shared hotel router can't lock the staff out; guests are counted by address, and the
 * login page is never blocked.
 */
class ThrottleRefusedRequests
{
    public const LIMIT = 30;

    public const WINDOW_SECONDS = 600;

    public function handle(Request $request, Closure $next, string $step = 'count'): Response
    {
        if ($step === 'block') {
            $key = 'refused:ip:'.$request->ip();

            if (! $request->user() && ! $request->is('login') && RateLimiter::tooManyAttempts($key, self::LIMIT)) {
                throw new TooManyRequestsHttpException(RateLimiter::availableIn($key));
            }

            return $next($request);
        }

        $response = $next($request);

        if (in_array($response->getStatusCode(), [403, 404], true) && ! self::isStaticFile($request)) {
            $key = $request->user() ? 'refused:user:'.$request->user()->id : 'refused:ip:'.$request->ip();
            RateLimiter::hit($key, self::WINDOW_SECONDS);

            if (RateLimiter::attempts($key) === self::LIMIT) {
                SecurityLog::repeatedRefusals($request, self::LIMIT, self::WINDOW_SECONDS);
            }
        }

        return $response;
    }

    /**
     * A page's missing picture or font is not probing. Judged by the URL, not by headers the sender controls.
     */
    private static function isStaticFile(Request $request): bool
    {
        return (bool) preg_match('/\.(png|jpe?g|gif|svg|webp|ico|css|js|map|woff2?|ttf|eot)$/i', $request->path());
    }
}
