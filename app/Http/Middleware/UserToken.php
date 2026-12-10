<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UserToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = $request->bearerToken();
        $token = $plainToken
            ? ApiToken::with('user')->where('token_hash', hash('sha256', $plainToken))->first()
            : null;

        if (!$token || !$token->user || ($token->expires_at && $token->expires_at->isPast())) {
            return response()->json(['message' => 'Benutzeranmeldung erforderlich.'], 401);
        }

        $token->forceFill(['last_used_at' => now()])->save();
        $request->attributes->set('andock_user', $token->user);
        $request->attributes->set('andock_api_token', $token);

        return $next($request);
    }
}
