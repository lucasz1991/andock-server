<?php

namespace App\Support;

use App\Http\Controllers\Api\V1\StatusController;
use App\Models\Agent;
use App\Models\Device;
use Illuminate\Support\Collection;

/**
 * One phone can reach the server on several routes: through each computer it is attached to
 * and directly through its own app. Every route is one row in `devices`; rows of one site
 * with the same device id are the same phone.
 *
 * The computer route comes first while it works, because only the computer can record,
 * watch and take screenshots. The direct route takes over when no computer reaches the phone.
 */
class Routes
{
    /** How present the phone is on this route: a route is only as present as the agent that reports it. */
    public static function presence(Device $row): string
    {
        $agent = StatusController::presence($row->agent?->last_seen_at);

        return $agent === 'offline' || $row->state !== 'device' ? 'offline' : $agent;
    }

    /** Lower is better. */
    public static function rank(Device $row): int
    {
        $phone = (bool) $row->agent?->isPhone();

        return match (self::presence($row)) {
            'online' => $phone ? 1 : 0,
            'delayed' => $phone ? 3 : 2,
            default => $phone ? 5 : 4,
        };
    }

    /**
     * @param  Collection<int, Device>  $rows  with `agent` loaded
     * @return Collection<int, Device> best route first
     */
    public static function sorted(Collection $rows): Collection
    {
        return $rows->sort(fn (Device $a, Device $b) => [self::rank($a), -($a->seen_at?->getTimestamp() ?? 0), $a->id] <=> [self::rank($b), -($b->seen_at?->getTimestamp() ?? 0), $b->id])->values();
    }

    /** All rows that stand for the same phone as this one. */
    public static function siblings(Device $row): Collection
    {
        return Device::with(['site:id,name', 'agent'])->where('site_id', $row->site_id)->where('device_id', $row->device_id)->get();
    }

    /**
     * One device out of its routes: the best route carries it, the data is the newest any route delivered.
     *
     * @param  Collection<int, Device>  $rows  rows of one phone, with `agent` loaded
     */
    public static function merge(Collection $rows): Device
    {
        $rows = self::sorted($rows);
        /** @var Device $device */
        $device = $rows->first();
        $computer = $rows->first(fn (Device $row) => !$row->agent?->isPhone());

        foreach (['info', 'sensors', 'cameras'] as $field) {
            $newest = $rows->filter(fn (Device $row) => $row->getAttribute($field) !== null)->sortByDesc(fn (Device $row) => $row->getAttribute($field.'_at')?->getTimestamp() ?? 0)->first();
            if ($newest && $newest !== $device) {
                $device->setAttribute($field, $newest->getAttribute($field));
                $device->setAttribute($field.'_at', $newest->getAttribute($field.'_at'));
            }
        }
        if ($computer && $computer !== $device) {
            // Names are given at the computer.
            foreach (['name', 'model'] as $field) if ($computer->getAttribute($field)) $device->setAttribute($field, $computer->getAttribute($field));
        }
        // A computer and, since Andock Mobil 0.5, the phone app itself can watch. Only one holds the camera at a time:
        // the best route that reports a state carries it, else the computer's (empty) state stands as before.
        $watching = $rows->first(fn (Device $row) => $row->monitoring !== null) ?? $computer;
        if ($watching && $watching !== $device) {
            $device->setAttribute('monitoring', $watching->monitoring);
            $device->setAttribute('monitoring_at', $watching->monitoring_at);
        }
        // The picture is fetched by the row that holds it, whichever route carries the phone now.
        $preview = $rows->filter(fn (Device $row) => $row->preview_path !== null)->sortByDesc(fn (Device $row) => $row->preview_at?->getTimestamp() ?? 0)->first();
        $device->setAttribute('preview_at', $preview?->preview_at);
        $device->setAttribute('preview_device_id', $preview?->id);
        $device->setAttribute('seen_at', $rows->max('seen_at'));
        $device->setAttribute('presence', self::presence($device));
        $device->setAttribute('routes', $rows->map(fn (Device $row, int $index) => self::describe($row, $index === 0))->all());

        return $device;
    }

    /** @return array<string, mixed> */
    public static function describe(Device $row, bool $first): array
    {
        $agent = $row->agent;
        $presence = self::presence($row);

        return [
            'id' => $row->id,
            'agent_id' => $row->agent_id,
            'agent' => $agent?->name,
            'kind' => $agent?->kind ?? Agent::COMPUTER,
            'connection' => $row->connection,
            'network' => $agent?->isPhone() ? ($row->payload['network'] ?? null) : null,
            'serial' => $row->serial,
            'host' => $row->host,
            'state' => $row->state,
            'presence' => $presence,
            'active' => $first && $presence !== 'offline',
            'seen_at' => $row->seen_at,
            'agent_seen_at' => $agent?->last_seen_at,
            'capabilities' => $agent?->capabilities ?? [],
            'app_version' => $agent?->meta['app_version'] ?? null,
            'platform' => $agent?->meta['platform'] ?? null,
            'data_usage' => $agent?->isPhone() ? ($agent->meta['data_usage'] ?? null) : null,
        ];
    }

    /**
     * Where a command for a device goes: to the best route that can run it.
     *
     * @return array{0: Agent, 1: string|null} the agent and the id it knows the device by
     */
    public static function target(Agent $agent, ?string $deviceId, string $type): array
    {
        if ($deviceId === null || $deviceId === '') return [$agent, $deviceId];
        $row = Device::where('agent_id', $agent->id)->where(fn ($query) => $query->where('serial', $deviceId)->orWhere('device_id', $deviceId))->first();
        if (!$row) return [$agent, $deviceId];
        $able = self::siblings($row)->filter(fn (Device $route) => in_array($type, $route->agent?->capabilities ?? [], true));
        $best = self::sorted($able)->first();
        if (!$best || $best->agent_id === $agent->id) return [$agent, $deviceId];

        return [$best->agent, self::key($best)];
    }

    /** The id an agent expects in a command: computers address a phone by its serial. */
    public static function key(Device $row): string
    {
        return $row->agent?->isPhone() ? $row->device_id : ($row->serial ?: $row->device_id);
    }
}
