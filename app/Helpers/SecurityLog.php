<?php

namespace App\Helpers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * HAMS (TI2-70, TI2-22 AC11): one format for every blocked cross-property request in the security log.
 */
class SecurityLog
{
    /**
     * @param  class-string  $model  the model the request tried to reach
     * @param  array<int, int>  $ids
     */
    public static function blockedCrossPropertyRequest(Request $request, string $model, array $ids): void
    {
        $user = $request->user();

        Log::channel('security')->warning('Blocked cross-property request', [
            'user_id' => $user?->id,
            'username' => $user?->username,
            'method' => $request->method(),
            'url' => $request->url(),
            'ip' => $request->ip(),
            'model' => $model,
            'ids' => $ids,
        ]);
    }

    /**
     * HAMS (TI2-186): one address got "not found" or "no access" too often and is now being slowed down.
     */
    public static function repeatedRefusals(Request $request, int $count, int $seconds): void
    {
        $user = $request->user();

        Log::channel('security')->warning('Repeated not found or no access', [
            'user_id' => $user?->id,
            'username' => $user?->username,
            'ip' => $request->ip(),
            'count' => $count,
            'seconds' => $seconds,
            'last_url' => $request->url(),
        ]);
    }

    /**
     * TI2-186: one address failed to sign in this many times, whatever usernames it tried.
     */
    public static function manyFailedSignIns(Request $request, int $count, int $seconds): void
    {
        Log::channel('security')->warning('Many failed sign-ins from one address', [
            'ip' => $request->ip(),
            'count' => $count,
            'seconds' => $seconds,
            'last_username' => (string) $request->input('username'),
        ]);
    }
}
