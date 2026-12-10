<?php

namespace App\Http\Middleware;

use App\Models\Agent;
use App\Models\Command;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AgentToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $agent = Agent::find($request->route('agent'));
        if (!$agent && ($command = $request->route('command')) instanceof Command) {
            $agent = Agent::find($command->agent_id);
        }
        $token = $request->bearerToken();
        if (!$agent && $token && !$request->route('agent') && !$request->route('command')) {
            // Routes without an agent or command in the path, such as the recording upload.
            $agent = Agent::where('token_hash', hash('sha256', $token))->first();
        }
        if (!$agent || !$token || !hash_equals($agent->token_hash, hash('sha256', $token))) {
            return response()->json(['message' => 'Agent nicht authentifiziert.'], 401);
        }
        $request->attributes->set('andock_agent', $agent);
        return $next($request);
    }
}
