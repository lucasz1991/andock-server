<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Command;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CommandController extends Controller
{
    private const TYPES = ['device_info', 'screenshot', 'list_cameras', 'wlan_enable', 'wlan_connect', 'wlan_disconnect'];

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['agent_id' => ['required', 'exists:agents,id'], 'device_id' => ['nullable', 'string', 'max:200'], 'type' => ['required', 'in:'.implode(',', self::TYPES)], 'payload' => ['sometimes', 'array'], 'expires_at' => ['nullable', 'date']]);
        $agent = Agent::findOrFail($data['agent_id']);
        abort_unless($agent->site()->where('user_id', $request->attributes->get('andock_user')->id)->exists(), 403);
        $command = Command::create(['id' => (string) Str::uuid(), 'site_id' => $agent->site_id, 'agent_id' => $agent->id, 'device_id' => $data['device_id'] ?? null, 'type' => $data['type'], 'payload' => $data['payload'] ?? [], 'expires_at' => $data['expires_at'] ?? now()->addMinutes(5)]);
        AuditLog::create(['site_id' => $agent->site_id, 'agent_id' => $agent->id, 'command_id' => $command->id, 'action' => 'command.queued', 'actor' => 'api']);
        return response()->json(['command' => $command], 202);
    }

    public function result(Request $request, Command $command): JsonResponse
    {
        /** @var Agent $agent */
        $agent = $request->attributes->get('andock_agent');
        if ($command->agent_id !== $agent->id) return response()->json(['message' => 'Befehl gehört nicht zu diesem Agenten.'], 403);
        $data = $request->validate(['status' => ['required', 'in:succeeded,failed'], 'result' => ['sometimes', 'array'], 'error' => ['nullable', 'string', 'max:4000']]);
        $command->update(['status' => $data['status'], 'completed_at' => now(), 'result' => $data['result'] ?? null, 'error' => $data['error'] ?? null]);
        AuditLog::create(['site_id' => $agent->site_id, 'agent_id' => $agent->id, 'command_id' => $command->id, 'action' => 'command.'.$data['status'], 'meta' => ['error' => $data['error'] ?? null]]);
        return response()->json(['ok' => true]);
    }
}
