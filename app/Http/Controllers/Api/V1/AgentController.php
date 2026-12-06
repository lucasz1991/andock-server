<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Site;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AgentController extends Controller
{
    public function enroll(Request $request): JsonResponse
    {
        $data = $request->validate([
            'agent_id' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120'],
            'site_name' => ['required', 'string', 'max:120'],
            'capabilities' => ['sometimes', 'array'],
        ]);
        /** @var User $user */
        $user = $request->attributes->get('andock_user');
        $slug = Str::slug($data['site_name']) ?: 'standort';
        if (Site::where('slug', $slug)->where(function ($query) use ($user) { $query->whereNull('user_id')->orWhere('user_id', '!=', $user->id); })->exists()) $slug .= '-'.$user->id;
        $existing = Agent::with('site')->where('agent_id', $data['agent_id'])->first();
        if ($existing && $existing->site?->user_id !== $user->id) return response()->json(['message' => 'Dieser Agent ist bereits einem anderen Benutzer zugeordnet.'], 409);
        $site = Site::firstOrCreate(['user_id' => $user->id, 'slug' => $slug], ['name' => $data['site_name']]);
        $token = Str::random(64);
        $agent = Agent::updateOrCreate(
            ['agent_id' => $data['agent_id']],
            ['site_id' => $site->id, 'name' => $data['name'], 'token_hash' => hash('sha256', $token), 'capabilities' => $data['capabilities'] ?? [], 'last_seen_at' => now(), 'last_error' => null]
        );
        AuditLog::create(['site_id' => $site->id, 'agent_id' => $agent->id, 'action' => 'agent.enrolled', 'actor' => 'user:'.$user->id]);
        return response()->json(['agent_id' => $agent->id, 'agent_key' => $agent->agent_id, 'site_id' => $site->id, 'token' => $token], 201);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        /** @var Agent $agent */
        $agent = $request->attributes->get('andock_agent');
        $data = $request->validate(['devices' => ['sometimes', 'array'], 'meta' => ['sometimes', 'array'], 'capabilities' => ['sometimes', 'array']]);
        DB::transaction(function () use ($agent, $data): void {
            $agent->update(['last_seen_at' => now(), 'last_error' => null, 'meta' => $data['meta'] ?? $agent->meta, 'capabilities' => $data['capabilities'] ?? $agent->capabilities]);
            foreach (array_slice($data['devices'] ?? [], 0, 128) as $device) {
                if (!is_array($device) || empty($device['id'])) continue;
                Device::updateOrCreate(['agent_id' => $agent->id, 'device_id' => (string) $device['id']], [
                    'site_id' => $agent->site_id, 'serial' => $device['serial'] ?? null, 'name' => $device['name'] ?? null, 'model' => $device['model'] ?? null,
                    'state' => $device['state'] ?? null, 'connection' => $device['connection'] ?? null, 'host' => $device['host'] ?? null,
                    'payload' => $device, 'seen_at' => now(),
                ]);
            }
        });
        return response()->json(['ok' => true, 'server_time' => now()->toIso8601String()]);
    }

    public function nextCommand(Request $request): JsonResponse
    {
        /** @var Agent $agent */
        $agent = $request->attributes->get('andock_agent');
        $command = $agent->site->commands()->where('agent_id', $agent->id)->where('status', 'queued')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->oldest()->first();
        if (!$command) return response()->json(['command' => null]);
        $command->update(['status' => 'dispatched', 'started_at' => now()]);
        AuditLog::create(['site_id' => $agent->site_id, 'agent_id' => $agent->id, 'command_id' => $command->id, 'action' => 'command.dispatched']);
        return response()->json(['command' => $command->only(['id', 'type', 'device_id', 'payload', 'expires_at'])]);
    }
}
