<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Command;
use App\Models\Device;
use App\Models\Site;
use App\Models\User;
use App\Support\Routes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
        $existing = Agent::with('site')->where('agent_id', $data['agent_id'])->first();
        if ($existing && ($existing->site?->user_id !== $user->id || $existing->isPhone())) {
            return response()->json(['message' => 'Dieser Agent ist bereits einem anderen Benutzer zugeordnet.'], 409);
        }
        $site = Site::forUser($user, $data['site_name']);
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
        $data = $request->validate(['devices' => ['sometimes', 'array'], 'meta' => ['sometimes', 'array'], 'capabilities' => ['sometimes', 'array'], 'monitoring' => ['sometimes', 'array', 'max:128'], 'vision' => ['sometimes', 'nullable', 'array']]);
        DB::transaction(function () use ($agent, $data): void {
            $agent->update(['last_seen_at' => now(), 'last_error' => null, 'meta' => $data['meta'] ?? $agent->meta, 'capabilities' => $data['capabilities'] ?? $agent->capabilities]);
            if ($agent->isPhone()) {
                // A phone speaks for itself only, and always on the direct route.
                $data['devices'] = array_values(array_filter($data['devices'] ?? [], fn ($device) => is_array($device) && (string) ($device['id'] ?? '') === $agent->device_key));
                foreach ($data['devices'] as &$own) $own = ['serial' => null, 'host' => null, 'connection' => 'direct'] + $own;
                unset($own);
            }
            foreach (array_slice($data['devices'] ?? [], 0, 128) as $device) {
                if (!is_array($device) || empty($device['id'])) continue;
                $info = $agent->isPhone() && is_array($device['info'] ?? null) ? $device['info'] : null;
                unset($device['info']);
                Device::updateOrCreate(['agent_id' => $agent->id, 'device_id' => (string) $device['id']], [
                    'site_id' => $agent->site_id, 'serial' => $device['serial'] ?? null, 'name' => $device['name'] ?? null, 'model' => $device['model'] ?? null,
                    'state' => $device['state'] ?? null, 'connection' => $device['connection'] ?? null, 'host' => $device['host'] ?? null,
                    'payload' => $device, 'seen_at' => now(),
                ] + ($info ? ['info' => $info, 'info_at' => now()] : []));
            }
            if (array_key_exists('devices', $data)) {
                // Devices missing from this report are no longer attached to the computer.
                $reported = collect($data['devices'])->filter(fn ($device) => is_array($device) && !empty($device['id']))->map(fn ($device) => (string) $device['id']);
                Device::where('agent_id', $agent->id)->whereNotIn('device_id', $reported)->where(fn ($q) => $q->whereNull('state')->orWhere('state', '!=', 'offline'))->update(['state' => 'offline']);
            }
            if (array_key_exists('vision', $data)) $agent->update(['vision' => $data['vision']]);
            if (array_key_exists('monitoring', $data)) {
                // The client lists every device it holds monitoring rules for; the rest have none.
                $reported = [];
                foreach ($data['monitoring'] as $entry) {
                    if (!is_array($entry) || empty($entry['device'])) continue;
                    $device = Device::where('agent_id', $agent->id)->where(fn ($q) => $q->where('device_id', (string) $entry['device'])->orWhere('serial', (string) $entry['device']))->first();
                    if (!$device) continue;
                    $device->update(['monitoring' => array_diff_key($entry, ['device' => 0]), 'monitoring_at' => now()]);
                    $reported[] = $device->id;
                }
                Device::where('agent_id', $agent->id)->whereNotIn('id', $reported)->whereNotNull('monitoring')->update(['monitoring' => null, 'monitoring_at' => now()]);
            }
        });
        // Previews only flow while the owner has a page open that shows them.
        $answer = ['ok' => true, 'server_time' => now()->toIso8601String(), 'previews' => Cache::has(self::previewsKey($agent->site?->user_id))];
        if ($agent->isPhone()) {
            // The phone shows whether it carries the device or stands by behind a computer.
            $row = Device::with('agent')->where('agent_id', $agent->id)->where('device_id', $agent->device_key)->first();
            $best = $row ? Routes::sorted(Routes::siblings($row))->first() : null;
            $answer += ['route' => !$best || $best->agent_id === $agent->id ? 'active' : 'standby', 'name' => $agent->name, 'site_name' => $agent->site?->name];
        }

        return response()->json($answer);
    }

    /** Cache key that says the user has a page open that shows previews. */
    public static function previewsKey(?int $userId): string
    {
        return 'previews-wanted:'.$userId;
    }

    /** The newest still picture of a phone this agent watches; one per route, the older one is replaced. */
    public function preview(Request $request): JsonResponse
    {
        /** @var Agent $agent */
        $agent = $request->attributes->get('andock_agent');
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:255'],
            'image' => ['required', 'file', 'max:1024'],
            'taken_at' => ['sometimes', 'nullable', 'date'],
        ]);
        // Trust the bytes, not the name or the declared type: only real PNG or JPEG pictures are served again later.
        $size = @getimagesize($request->file('image')->getRealPath());
        $ext = match ($size[2] ?? null) { IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', default => null };
        if (!$ext) throw ValidationException::withMessages(['image' => 'Das Vorschaubild muss ein PNG- oder JPEG-Bild sein.']);
        if ($size[0] < 1 || $size[1] < 1 || $size[0] > 1920 || $size[1] > 1920) throw ValidationException::withMessages(['image' => 'Das Vorschaubild darf höchstens 1920 × 1920 Pixel groß sein.']);

        $device = Device::where('agent_id', $agent->id)->where(fn ($q) => $q->where('device_id', $data['device_id'])->orWhere('serial', $data['device_id']))->first();
        abort_unless($device, 404);

        $disk = Storage::disk('local');
        $path = $disk->putFileAs('previews', $request->file('image'), $device->id.'.'.$ext);
        abort_unless($path, 500);
        $stale = 'previews/'.$device->id.'.'.($ext === 'png' ? 'jpg' : 'png');
        if ($disk->exists($stale)) $disk->delete($stale);
        // The desktop only sends pictures a few seconds old, so the server's clock is the better one: a computer
        // clock running ahead or behind must neither pass an old picture for new nor gray out a fresh one.
        $takenAt = isset($data['taken_at']) ? Carbon::parse($data['taken_at']) : null;
        if (!$takenAt || $takenAt->isFuture() || $takenAt->lt(now()->subSeconds(30))) $takenAt = now();
        $device->update(['preview_path' => $path, 'preview_at' => $takenAt]);

        return response()->json(['ok' => true, 'preview_at' => $device->preview_at->toIso8601String()]);
    }

    /** Rename a computer or move it, with everything it reported, to another site of the same user. */
    public function update(Request $request, Agent $agent): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('andock_user');
        abort_unless($agent->site()->where('user_id', $user->id)->exists(), 404);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:120'],
            'site_name' => ['sometimes', 'required', 'string', 'min:1', 'max:120'],
        ]);
        DB::transaction(function () use ($agent, $data, $user): void {
            if (isset($data['name'])) {
                $agent->name = trim($data['name']);
            }
            if (isset($data['site_name'])) {
                $site = Site::forUser($user, trim($data['site_name']));
                if ($site->id !== $agent->site_id) {
                    foreach (['devices', 'commands', 'recordings'] as $table) {
                        DB::table($table)->where('agent_id', $agent->id)->update(['site_id' => $site->id]);
                    }
                    // Phones that also report by themselves stay with their device.
                    $keys = Device::where('agent_id', $agent->id)->pluck('device_id');
                    foreach (Agent::where('site_id', $agent->site_id)->where('kind', Agent::PHONE)->whereIn('device_key', $keys)->get() as $phone) {
                        if (Device::where('site_id', $agent->site_id)->where('device_id', $phone->device_key)->whereNotIn('agent_id', [$agent->id, $phone->id])->exists()) continue;
                        foreach (['devices', 'commands'] as $table) DB::table($table)->where('agent_id', $phone->id)->update(['site_id' => $site->id]);
                        $phone->update(['site_id' => $site->id]);
                    }
                    $previous = $agent->site_id;
                    $agent->site_id = $site->id;
                }
            }
            $agent->save();
            if (isset($previous) && Agent::where('site_id', $previous)->doesntExist()) {
                // Everything the site held has moved with its last computer.
                Site::whereKey($previous)->delete();
            }
            AuditLog::create(['site_id' => $agent->site_id, 'agent_id' => $agent->id, 'action' => 'agent.updated', 'actor' => 'user:'.$user->id, 'meta' => $data]);
        });

        return response()->json(['agent' => $agent->fresh('site:id,name')->only(['id', 'site_id', 'name', 'site'])]);
    }

    /** Withdraws the access of a phone that reports by itself. Computers leave by signing out in Andock. */
    public function destroy(Request $request, Agent $agent): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('andock_user');
        abort_unless($agent->site()->where('user_id', $user->id)->exists(), 404);
        if (!$agent->isPhone()) return response()->json(['message' => 'Hier lässt sich nur der direkte Zugang eines Handys widerrufen.'], 422);
        AuditLog::create(['site_id' => $agent->site_id, 'action' => 'agent.revoked', 'actor' => 'user:'.$user->id, 'meta' => ['name' => $agent->name, 'device_id' => $agent->device_key]]);
        $agent->delete();

        return response()->json(['ok' => true]);
    }

    public function nextCommand(Request $request): JsonResponse
    {
        /** @var Agent $agent */
        $agent = $request->attributes->get('andock_agent');
        $next = fn () => Command::where('agent_id', $agent->id)->where('status', 'queued')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->oldest()->first();
        // Optional long poll: hold the request until a command arrives, so the dashboard gets its answer at once.
        $wait = max(0, min((int) $request->query('wait', 0), (int) config('andock.long_poll_seconds'), 30));
        $deadline = microtime(true) + $wait;
        while (!($command = $next()) && microtime(true) < $deadline) {
            usleep(400_000);
        }
        if (!$command) return response()->json(['command' => null]);
        $command->update(['status' => 'dispatched', 'started_at' => now()]);
        AuditLog::create(['site_id' => $agent->site_id, 'agent_id' => $agent->id, 'command_id' => $command->id, 'action' => 'command.dispatched']);
        return response()->json(['command' => $command->only(['id', 'type', 'device_id', 'payload', 'expires_at'])]);
    }
}
