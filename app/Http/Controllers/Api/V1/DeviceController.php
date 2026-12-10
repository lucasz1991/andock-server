<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Command;
use App\Models\Device;
use App\Models\Recording;
use App\Support\Routes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DeviceController extends Controller
{
    public function show(Request $request, Device $device): JsonResponse
    {
        abort_unless($device->site()->where('user_id', $request->attributes->get('andock_user')->id)->exists(), 404);
        // The page shows the phone, whichever of its routes the address names.
        $rows = Routes::siblings($device);
        $rows->each(fn (Device $row) => $row->agent?->setAttribute('presence', StatusController::presence($row->agent->last_seen_at)));
        $device = Routes::merge($rows);
        $device->agent?->makeHidden(['token_hash', 'vision', 'agent_id']);
        $device->makeHidden('payload');

        // Commands and pictures of this phone, on every route.
        $own = fn ($query) => $query->where(function ($query) use ($rows): void {
            foreach ($rows as $row) {
                $keys = array_values(array_unique(array_filter([$row->serial, $row->device_id])));
                $query->orWhere(fn ($route) => $route->where('agent_id', $row->agent_id)->whereIn('device_id', $keys));
            }
        });

        return response()->json([
            'device' => $device,
            'commands' => Command::with('agent:id,name,kind')->where($own)->latest()->limit(20)->get()->each->withoutSdp(),
            'screenshots' => Recording::where($own)->where('reason', 'screenshot')
                ->where('status', 'available')->latest('recorded_at')->limit(24)->get(['id', 'name', 'bytes', 'recorded_at']),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /** The newest still picture of this route, as the agent last sent it. */
    public function preview(Request $request, Device $device): BinaryFileResponse
    {
        abort_unless($device->site()->where('user_id', $request->attributes->get('andock_user')->id)->exists(), 404);
        $disk = Storage::disk('local');
        abort_unless($device->preview_path && $disk->exists($device->preview_path), 404);
        // The type follows the extension the upload check gave the file, never what the agent claimed.
        $type = str_ends_with($device->preview_path, '.png') ? 'image/png' : 'image/jpeg';

        // The wall asks with ?v=<preview_at>: a new picture gets a new address, so a versioned one may stay
        // cached instead of being fetched again on every poll.
        $versioned = $request->query('v') === $device->preview_at?->toISOString();

        return response()->file($disk->path($device->preview_path), [
            'Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => $versioned ? 'private, max-age=86400' : 'private, no-cache',
        ])->setPrivate(); // A file response marks itself public otherwise; this picture is the owner's only.
    }
}
