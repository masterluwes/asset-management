<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class HamsPropertyAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        if (! $user->isActivated() || ! $user->hasActivePropertyAccess()) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            if ($request->is('api/*') || $request->expectsJson() || $request->bearerToken()) {
                $token = $user->token();
                if ($token && method_exists($token, 'revoke')) {
                    $token->revoke();
                }

                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route('login')->with('error', trans('auth/message.account_not_found'));
        }

        if ($request->routeIs('hams.properties.*')) {
            abort_unless($user->isSuperUser(), 403);

            return $next($request);
        }

        // Native Snipe-IT superusers bypass every Gate and company scope.
        // Once hotels exist, expose only tenant-aware operations and self-service.
        if (DB::table('companies')->whereNotNull('property_code')->exists()) {
            $request->attributes->set('hamsManaged', true);
            if (! $user->isSuperUser()) {
                $ids = DB::table('company_user')->join('companies', 'companies.id', '=', 'company_user.company_id')
                    ->where('user_id', $user->id)->whereNotNull('property_code')->where('property_active', true)
                    ->pluck('companies.id')->all();
                // A malformed multi-hotel membership must never combine data sets.
                abort_if(count($ids) > 1, 403);
                $request->attributes->set('hamsCompanyIds', $ids);
                if ($request->isMethod('GET') && $request->routeIs('api.companies.selectlist', 'api.companies.index',
                    'api.companies.show', 'hardware.index', 'api.assets.index', 'locations.index', 'api.locations.index')) {
                    if ($request->routeIs('api.companies.show')) {
                        abort_unless(in_array((string) collect($request->route()->parameters())->first(), array_map('strval', $ids), true), 403);
                    }
                    if ($request->filled('company_id')) {
                        abort_unless(in_array($request->input('company_id'), $ids), 403);
                    }

                    return $next($request);
                }
            }
            $allowed = $request->routeIs('home', 'hams.workspace', 'hams.locations.*', 'hams.assets.*', 'hams.inspections.*', 'logout.*', 'login', 'profile',
                'account.password.*', 'api.users.me', 'two-factor*')
                || $request->is('two-factor', 'two-factor-enroll');
            abort_unless($allowed, 403);
        }

        return $next($request);
    }
}
