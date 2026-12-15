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
}
