<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Command;
use App\Models\Device;
use App\Models\Event;
use App\Models\Recording;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    /** At most one mail per device in this time, however often the trigger fires. */
    public const MAIL_PAUSE_SECONDS = 600;

    /** Command that carries an acknowledgement from the dashboard to the computer at the site. */
    public const ACK = 'event_ack';

    private const LABELS = ['persons' => 'Person', 'objects' => 'Objekt', 'faces' => 'Gesicht', 'motion' => 'Bewegung'];

    /**
     * The computer reports a trigger when it starts recording and again, under
     * the same id, when the recording has ended.
     */
    public function store(Request $request): JsonResponse
    {
        /** @var Agent $agent */
        $agent = $request->attributes->get('andock_agent');
        $data = $request->validate([
            'id' => ['required', 'uuid'],
            'device_id' => ['nullable', 'string', 'max:200'],
            'area' => ['nullable', 'string', 'max:120'],
            'kinds' => ['required', 'array', 'min:1', 'max:4'],
            'kinds.*' => [Rule::in(Event::KINDS)],
            'started_at' => ['required', 'date'],
            'ended_at' => ['nullable', 'date', 'after_or_equal:started_at'],
            'recording_key' => ['nullable', 'string', 'max:500'],
            'level' => ['nullable', Rule::in(Event::LEVELS)],
            'acknowledged_at' => ['nullable', 'date'],
        ]);
        $event = Event::find($data['id']);
        if ($event && $event->agent_id !== $agent->id) {
            return response()->json(['message' => 'Ereignis gehört nicht zu diesem Agenten.'], 403);
        }
        $fields = ['device_id' => $data['device_id'] ?? null, 'area' => $data['area'] ?? null, 'kinds' => array_values(array_unique($data['kinds'])),
            'started_at' => $request->date('started_at'), 'ended_at' => $request->date('ended_at'), 'recording_key' => $data['recording_key'] ?? null,
            'level' => $data['level'] ?? null, 'acknowledged_at' => $request->date('acknowledged_at')];
        // The first acknowledgement stands, whether it came from the site or from the dashboard.
        if ($event?->acknowledged_at) unset($fields['acknowledged_at']);
        if ($event) {
            $event->update(array_filter($fields, fn ($value) => $value !== null));
        } else {
            $event = Event::create(['id' => $data['id'], 'site_id' => $agent->site_id, 'agent_id' => $agent->id] + $fields);
            $this->notify($agent, $event);
        }

        return response()->json(['event' => $event], $event->wasRecentlyCreated ? 201 : 200);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Event::with(['site:id,name', 'agent:id,name'])
            ->whereHas('site', fn ($sites) => $sites->where('user_id', $request->attributes->get('andock_user')->id))
            ->latest('started_at');
        if ($request->filled('site_id')) $query->where('site_id', $request->integer('site_id'));
        if ($request->filled('agent_id')) $query->where('agent_id', $request->integer('agent_id'));
        if ($request->filled('device_id')) $query->where('device_id', $request->string('device_id'));
        if (in_array($request->input('kind'), Event::KINDS, true)) $query->whereJsonContains('kinds', $request->input('kind'));
        if ($request->input('level') === 'hint') $query->where('level', 'hint');
        if ($request->input('level') === 'alarm') $query->where(fn ($q) => $q->where('level', 'alarm')->orWhereNull('level'));
        if ($request->boolean('open')) $query->whereNull('acknowledged_at');
        $range = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        if (!empty($range['from'])) $query->where('started_at', '>=', $request->date('from'));
        if (!empty($range['to'])) $query->where('started_at', '<=', $request->date('to'));
        $events = $query->paginate(min($request->integer('per_page', 25), 200));

        // Attach the recording the computer wrote for the event, where its archive already lists it.
        $keys = $events->getCollection()->pluck('recording_key')->filter()->unique();
        $recordings = $keys->isEmpty() ? collect() : Recording::whereIn('agent_id', $events->getCollection()->pluck('agent_id')->unique())
            ->whereIn('local_key', $keys)->get(['id', 'agent_id', 'local_key', 'status']);
        $events->getCollection()->each(fn (Event $event) => $event->setAttribute('recording', $event->recording_key
            ? $recordings->first(fn (Recording $recording) => $recording->agent_id === $event->agent_id && $recording->local_key === $event->recording_key)?->only(['id', 'status'])
            : null));

        return response()->json(['events' => $events]);
    }

    /** The owner acknowledges an event in the dashboard; the computer at the site is told, so its own list follows. */
    public function acknowledge(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->site()->where('user_id', $request->attributes->get('andock_user')->id)->exists(), 404);
        if (!$event->acknowledged_at) {
            $event->update(['acknowledged_at' => now()]);
            $agent = $event->agent;
            if ($agent && in_array(self::ACK, $agent->capabilities ?? [], true)) {
                Command::create(['id' => (string) Str::uuid(), 'site_id' => $event->site_id, 'agent_id' => $agent->id, 'device_id' => $event->device_id, 'type' => self::ACK,
                    'payload' => ['id' => $event->id, 'acknowledged_at' => $event->acknowledged_at->toIso8601String()], 'expires_at' => now()->addDay()]);
            }
        }

        return response()->json(['event' => $event]);
    }

    /** Tells the owner by mail, if they asked for it. Hints stay silent. A failing mail server must not fail the report. */
    private function notify(Agent $agent, Event $event): void
    {
        $user = $agent->site?->user;
        if ($event->level === 'hint') return;
        if (!$user?->notify_events || !Cache::add('event-mail:'.$agent->id.':'.$event->device_id, true, self::MAIL_PAUSE_SECONDS)) {
            return;
        }
        $device = Device::where('agent_id', $agent->id)->where(fn ($q) => $q->where('device_id', $event->device_id)->orWhere('serial', $event->device_id))->first();
        $what = implode(' und ', array_map(fn ($kind) => self::LABELS[$kind] ?? $kind, $event->kinds));
        $text = implode("\n", [
            'Andock hat ein Ereignis aufgezeichnet.', '',
            'Auslöser: '.$what, 'Bereich: '.($event->area ?: '–'),
            'Gerät: '.($device?->name ?: $device?->model ?: $event->device_id ?: '–'),
            'Standort: '.$agent->site->name.' · '.$agent->name,
            'Zeit: '.$event->started_at->timezone(config('app.timezone'))->format('d.m.Y H:i:s').' ('.config('app.timezone').')', '',
            'Ereignisse ansehen: '.url('/events'), '',
            'Weitere Ereignisse dieses Geräts melden wir frühestens in '.(self::MAIL_PAUSE_SECONDS / 60).' Minuten. Abschalten kannst du die Mails unter Einstellungen.',
        ]);
        try {
            Mail::raw($text, fn ($mail) => $mail->to($user->email)->subject('Andock: '.$what.' · '.$agent->site->name));
        } catch (\Throwable $error) {
            Log::warning('Event mail failed: '.$error->getMessage());
        }
    }
}
