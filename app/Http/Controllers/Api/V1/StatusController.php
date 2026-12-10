<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Command;
use App\Models\Device;
use App\Models\Site;
use App\Support\IceServers;
use App\Support\Routes;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class StatusController extends Controller
{
    /** The agent reports every 15 seconds; three missed reports count as delayed. */
    public const ONLINE_SECONDS = 45;

    public const DELAYED_SECONDS = 300;

    public function __invoke(Request $request): JsonResponse
    {
        $userId = $request->attributes->get('andock_user')->id;
        $siteIds = Site::where('user_id', $userId)->pluck('id');
        // A page that shows previews asks with every poll; the agents send pictures while the mark lasts.
        if ($request->boolean('previews')) Cache::put(AgentController::previewsKey($userId), true, 120);

        $all = Agent::with('site:id,name')->whereIn('site_id', $siteIds)->orderBy('name')
            ->get(['id', 'site_id', 'agent_id', 'name', 'kind', 'device_key', 'last_seen_at', 'last_error', 'capabilities', 'meta', 'vision'])
            ->each(fn (Agent $agent) => $agent->setAttribute('presence', self::presence($agent->last_seen_at)));
        // Phones that report by themselves are routes of a device, not computers of a site.
        [$phones, $agents] = $all->partition(fn (Agent $agent) => $agent->isPhone());

        // One phone can come in on several routes; the list shows it once, carried by the best one.
        $devices = Device::with(['site:id,name', 'agent:id,name,kind,last_seen_at,capabilities,meta'])->whereIn('site_id', $siteIds)->get()
            ->groupBy(fn (Device $device) => $device->site_id.'|'.$device->device_id)
            ->map(fn ($rows) => Routes::merge($rows))
            ->sortBy(fn (Device $device) => mb_strtolower((string) ($device->name ?: $device->model ?: $device->device_id)))->values()
            // The list only needs the summary; the device page loads the rest.
            ->each(function (Device $device): void {
                $device->makeHidden(['payload', 'sensors', 'cameras']);
                $device->agent?->makeHidden(['capabilities', 'meta', 'last_seen_at']);
            });
        $perSite = $devices->countBy('site_id');

        return response()->json([
            'sites' => Site::withCount(['agents' => fn ($query) => $query->where('kind', Agent::COMPUTER), 'recordings'])->whereIn('id', $siteIds)->orderBy('name')->get(['id', 'name', 'slug'])
                ->each(fn (Site $site) => $site->setAttribute('devices_count', $perSite[$site->id] ?? 0)),
            'agents' => $agents->values(),
            'phones' => $phones->values()->each->makeHidden(['vision', 'last_error']),
            'devices' => $devices,
            'commands' => Command::with('agent:id,name')->whereIn('site_id', $siteIds)->latest()->limit(50)->get()->each->withoutSdp(),
            'live' => ['ice_servers' => config('andock.ice_servers'), 'relay' => IceServers::relay(), 'answer_seconds' => CommandController::LIVE_SECONDS],
            'account' => ['notify_events' => (bool) $request->attributes->get('andock_user')->notify_events],
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public static function presence(?CarbonInterface $seenAt): string
    {
        if (!$seenAt) {
            return 'offline';
        }

        $age = $seenAt->diffInSeconds(now(), true);

        return match (true) {
            $age <= self::ONLINE_SECONDS => 'online',
            $age <= self::DELAYED_SECONDS => 'delayed',
            default => 'offline',
        };
    }
}
