<?php

namespace App\Http\Middleware;

use App\Helpers\SecurityLog;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
            $userId = self::signedInUserId($request);
            $key = $userId ? 'refused:user:'.$userId : 'refused:ip:'.$request->ip();
            RateLimiter::hit($key, self::WINDOW_SECONDS);

            if (RateLimiter::attempts($key) === self::LIMIT) {
                SecurityLog::repeatedRefusals($request, self::LIMIT, self::WINDOW_SECONDS);
            }
        }

        return $response;
    }

    /**
     * Who is signed in. A URL that matches no route never reaches the web group, so the session is not
     * started; read it from the session cookie so the miss counts against the account, not the shared address.
     */
    private static function signedInUserId(Request $request): ?int
    {
        if ($request->user()) {
            return $request->user()->id;
        }

        $name = config('session.cookie');
        $cookie = $request->cookies->get($name);
        if ($request->route() || ! is_string($cookie)) {
            return null;
        }

        try {
            $encrypter = app('encrypter');
            $sessionId = CookieValuePrefix::validate($name, $encrypter->decrypt($cookie, false), $encrypter->getAllKeys());
        } catch (DecryptException) {
            return null;
        }
        if (! $sessionId) {
            return null;
        }

        // A copy, so the request's own session is left untouched.
        $session = clone app('session')->driver();
        $session->setId($sessionId);
        $session->start();
        $userId = $session->get(Auth::guard('web')->getName());

        return is_numeric($userId) ? (int) $userId : null;
    }

    /**
     * A page's missing picture or font is not probing. Judged by the URL, not by headers the sender controls.
     */
    private static function isStaticFile(Request $request): bool
    {
        return (bool) preg_match('/\.(png|jpe?g|gif|svg|webp|ico|css|js|map|woff2?|ttf|eot)$/i', $request->path());
    }
}
