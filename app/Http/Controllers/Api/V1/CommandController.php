<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Command;
use App\Models\Device;
use App\Models\Recording;
use App\Support\IceServers;
use App\Support\Routes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CommandController extends Controller
{
    private const TYPES = ['device_info', 'sensor_snapshot', 'screenshot', 'list_cameras', 'monitoring_start', 'monitoring_stop', 'monitoring_config', 'vision_config', 'live_start', 'live_stop', 'wlan_enable', 'wlan_connect', 'wlan_disconnect'];

    /** Limits of the client's vision settings (src/vision-settings.js). */
    private const VISION_RANGES = [
        'personMin' => [15, 95], 'objectMin' => [15, 95], 'objectIou' => [10, 90], 'objectMinSize' => [0, 40], 'objectLimit' => [1, 80],
        'faceMin' => [30, 95], 'faceIou' => [10, 90], 'faceMinSize' => [12, 240], 'matchMin' => [35, 95], 'matchMargin' => [3, 35],
        'stableHits' => [1, 6], 'liveInterval' => [100, 10000], 'historyInterval' => [500, 60000],
    ];

    private const VISION_SWITCHES = ['detectPeople', 'detectObjects', 'detectFaces', 'matchProfiles', 'showConfidence'];

    /** Created by the server itself (RecordingController::requestUpload), not by the dashboard. */
    public const UPLOAD = 'upload_recording';

    /** Results of these commands are kept on the device as its last known data. */
    /** How long a computer may take to answer an offer for a live picture. */
    public const LIVE_SECONDS = 45;

    private const STORED = ['device_info' => 'info', 'sensor_snapshot' => 'sensors', 'list_cameras' => 'cameras'];

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['agent_id' => ['required', 'exists:agents,id'], 'device_id' => ['nullable', 'string', 'max:200'], 'type' => ['required', 'in:'.implode(',', self::TYPES)], 'payload' => ['sometimes', 'array'], 'expires_at' => ['nullable', 'date']]);
        $agent = Agent::findOrFail($data['agent_id']);
        abort_unless($agent->site()->where('user_id', $request->attributes->get('andock_user')->id)->exists(), 403);
        $payload = self::payload($data['type'], $data['payload'] ?? []);
        $live = str_starts_with($data['type'], 'live_');
        if (($live || str_starts_with($data['type'], 'monitoring_')) && empty($data['device_id'])) abort(422, 'Für diesen Befehl fehlt das Gerät.');
        // An offer for a live picture is only worth answering while the browser still waits for it.
        if ($live) $data['expires_at'] = now()->addSeconds(self::LIVE_SECONDS);
        // A phone with several routes is asked on the best one that can do this.
        [$agent, $data['device_id']] = Routes::target($agent, $data['device_id'] ?? null, $data['type']);
        $command = Command::create(['id' => (string) Str::uuid(), 'site_id' => $agent->site_id, 'agent_id' => $agent->id, 'device_id' => $data['device_id'] ?? null, 'type' => $data['type'], 'payload' => $payload, 'expires_at' => $data['expires_at'] ?? now()->addMinutes(5)]);
        AuditLog::create(['site_id' => $agent->site_id, 'agent_id' => $agent->id, 'command_id' => $command->id, 'action' => 'command.queued', 'actor' => 'user:'.$request->attributes->get('andock_user')->id]);
        return response()->json(['command' => $command->withoutSdp()], 202);
    }

    /** One command with its full result; the dashboard reads the answer to its live offer here. */
    public function show(Request $request, Command $command): JsonResponse
    {
        abort_unless($command->site()->where('user_id', $request->attributes->get('andock_user')->id)->exists(), 404);

        // The TURN access in a live offer was made for the computer at the site.
        if (is_array($command->payload)) $command->setAttribute('payload', array_diff_key($command->payload, ['ice_servers' => 0]));

        return response()->json(['command' => $command, 'server_time' => now()->toIso8601String()]);
    }

    /** Settings sent to a site are checked here, so the client only ever receives values it can apply. */
    /**
     * STUN and TURN servers for the browser that is about to ask for a live picture. The TURN
     * access is made for this request and ends by itself; the computer at the site gets its own.
     */
    public function ice(Request $request): JsonResponse
    {
        return response()->json([
            'ice_servers' => IceServers::for('user-'.$request->attributes->get('andock_user')->id),
            'relay' => IceServers::relay(),
        ])->header('Cache-Control', 'no-store');
    }

    private static function payload(string $type, array $payload): array
    {
        if ($type === 'monitoring_config') {
            return Validator::make($payload, [
                'areas' => ['required', 'array', 'min:1', 'max:16'],
                'areas.*.name' => ['required', 'string', 'max:60'],
                'areas.*.enabled' => ['required', 'boolean'],
                'areas.*.kinds' => ['present', 'array', 'max:4'],
                'areas.*.kinds.*' => ['in:persons,objects,faces,motion'],
                'areas.*.combine' => ['required', 'in:all,any'],
                'areas.*.mode' => ['required', 'in:full,region'],
                'areas.*.region' => ['required', 'array'],
                'areas.*.region.x' => ['required', 'numeric', 'between:0,1'],
                'areas.*.region.y' => ['required', 'numeric', 'between:0,1'],
                'areas.*.region.w' => ['required', 'numeric', 'between:0.02,1'],
                'areas.*.region.h' => ['required', 'numeric', 'between:0.02,1'],
                'areas.*.region.angle' => ['nullable', 'numeric', 'between:-3.15,3.15'],
                'areas.*.count' => ['required', 'integer', 'between:1,50'],
                'areas.*.motion' => ['required', 'integer', 'between:1,100'],
                'lead' => ['required', 'integer', 'between:0,30'],
                'tail' => ['required', 'integer', 'between:1,300'],
            ])->validate();
        }
        if ($type === 'live_start') {
            // The offer of the browser (all its candidates included). The computer gets the same
            // ICE servers as the browser, so both look for a path the same way.
            $offer = Validator::make($payload, ['sdp' => ['required', 'string', 'starts_with:v=0', 'max:30000']])->validate();

            return $offer + ['ice_servers' => IceServers::for('site')];
        }
        if ($type === 'live_stop') return [];
        if ($type === 'vision_config') {
            $rules = ['settings' => ['required', 'array', 'min:1'], 'settings.objectModel' => ['sometimes', 'in:nanodet,yolox']];
            foreach (self::VISION_SWITCHES as $name) $rules['settings.'.$name] = ['sometimes', 'boolean'];
            foreach (self::VISION_RANGES as $name => [$min, $max]) $rules['settings.'.$name] = ['sometimes', 'integer', "between:$min,$max"];

            return Validator::make($payload, $rules)->validate();
        }

        return $payload;
    }

    public function result(Request $request, Command $command): JsonResponse
    {
        /** @var Agent $agent */
        $agent = $request->attributes->get('andock_agent');
        if ($command->agent_id !== $agent->id) return response()->json(['message' => 'Befehl gehört nicht zu diesem Agenten.'], 403);
        $data = $request->validate(['status' => ['required', 'in:succeeded,failed'], 'result' => ['sometimes', 'array'], 'error' => ['nullable', 'string', 'max:4000']]);
        $command->update(['status' => $data['status'], 'completed_at' => now(), 'result' => $data['result'] ?? null, 'error' => $data['error'] ?? null]);
        if ($command->type === self::UPLOAD && $data['status'] === 'failed') {
            // The file did not arrive: offer the request again.
            Recording::where('id', $command->payload['recording_id'] ?? null)->where('agent_id', $agent->id)->whereIn('status', ['requested', 'uploading'])->update(['status' => 'metadata']);
        }
        $column = self::STORED[$command->type] ?? null;
        if ($column && $data['status'] === 'succeeded' && isset($data['result']) && $command->device_id) {
            Device::forCommand($command)?->update([$column => $data['result'], $column.'_at' => now()]);
        }
        AuditLog::create(['site_id' => $agent->site_id, 'agent_id' => $agent->id, 'command_id' => $command->id, 'action' => 'command.'.$data['status'], 'meta' => ['error' => $data['error'] ?? null]]);
        if ($data['status'] === 'succeeded' && in_array($command->type, ['live_start', 'live_stop'], true)) {
            AuditLog::create(['site_id' => $agent->site_id, 'agent_id' => $agent->id, 'command_id' => $command->id, 'action' => $command->type === 'live_start' ? 'live.started' : 'live.stopped', 'meta' => ['device_id' => $command->device_id]]);
        }
        return response()->json(['ok' => true]);
    }
}
