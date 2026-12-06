<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Command;
use App\Models\Device;
use Illuminate\Http\JsonResponse;

class StatusController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'sites' => \App\Models\Site::withCount(['agents', 'devices', 'recordings'])->get(['id', 'name', 'slug']),
            'agents' => Agent::with('site:id,name')->latest('last_seen_at')->get(['id', 'site_id', 'agent_id', 'name', 'last_seen_at', 'last_error', 'capabilities']),
            'devices' => Device::with('site:id,name')->latest('seen_at')->get(),
            'commands' => Command::latest()->limit(50)->get(),
            'server_time' => now()->toIso8601String(),
        ]);
    }
}
