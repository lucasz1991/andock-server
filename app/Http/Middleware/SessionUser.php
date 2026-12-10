<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the browser dashboard call the control-plane controllers with its
 * login session, so no bearer token has to be placed in the page markup.
 */
class SessionUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (!$user) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Benutzeranmeldung erforderlich.'], 401)
                : redirect()->route('login');
        }

        $request->attributes->set('andock_user', $user);

        return $next($request);
    }
}
