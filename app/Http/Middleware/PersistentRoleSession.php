<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class PersistentRoleSession
{
    public const ONE_YEAR_MINUTES = 525600;
    public const COOKIE_NAME = 'ims_persistent_role';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->cookie(self::COOKIE_NAME) === '1') {
            config(['session.lifetime' => self::ONE_YEAR_MINUTES]);
        }

        $response = $next($request);

        /** @var \App\Models\Pengguna|null $user */
        $user = Auth::user();

        if ($user && $user->hasRole(['finance', 'admin'])) {
            config(['session.lifetime' => self::ONE_YEAR_MINUTES]);
            if ($request->cookie(self::COOKIE_NAME) !== '1') {
                Cookie::queue(self::COOKIE_NAME, '1', self::ONE_YEAR_MINUTES);
            }
        } elseif ($user && $request->hasCookie(self::COOKIE_NAME)) {
            Cookie::queue(Cookie::forget(self::COOKIE_NAME));
        }

        return $response;
    }
}
