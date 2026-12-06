<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.andock.admin_token');
        $provided = (string) ($request->header('X-Andock-Admin-Token') ?: $request->bearerToken());
        if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
            return response()->json(['message' => 'Administratorzugriff erforderlich.'], 401);
        }
        return $next($request);
    }
}
