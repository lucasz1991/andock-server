<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Command;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatusController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $userId = $request->attributes->get('andock_user')->id;
        $siteIds = \App\Models\Site::where('user_id', $userId)->pluck('id');
        return response()->json([
            'sites' => \App\Models\Site::withCount(['agents', 'devices', 'recordings'])->whereIn('id', $siteIds)->get(['id', 'name', 'slug']),
            'agents' => Agent::with('site:id,name')->whereIn('site_id', $siteIds)->latest('last_seen_at')->get(['id', 'site_id', 'agent_id', 'name', 'last_seen_at', 'last_error', 'capabilities']),
            'devices' => Device::with('site:id,name')->whereIn('site_id', $siteIds)->latest('seen_at')->get(),
            'commands' => Command::whereIn('site_id', $siteIds)->latest()->limit(50)->get(),
            'server_time' => now()->toIso8601String(),
        ]);
    }
}
