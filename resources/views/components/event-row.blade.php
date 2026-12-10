{{-- One trigger of the event recording. Expects an Alpine variable `event` in scope. --}}
<div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 py-3">
    <div class="min-w-0">
        <p class="truncate text-sm"><span class="mr-1 text-xs font-semibold uppercase tracking-wide" :class="event.level === 'hint' ? 'text-muted' : 'text-danger'" x-text="event.level === 'hint' ? 'Hinweis' : 'Alarm'"></span> <span x-text="eventKinds(event)"></span> <span class="text-muted">· <span x-text="event.area || 'Ohne Bereich'"></span></span></p>
        <p class="mt-1 text-xs text-muted">
            <span x-text="dateTime(event.started_at)"></span> · <span x-text="eventDuration(event)"></span> · <span x-text="recordingDevice(event)"></span> · <span x-text="event.site?.name ?? '–'"></span>
            <span x-show="event.acknowledged_at"> · quittiert <span x-text="dateTime(event.acknowledged_at)"></span></span>
        </p>
    </div>
    <button type="button" class="btn" x-show="!event.acknowledged_at" :disabled="Boolean(event.acknowledging)" @click="acknowledgeEvent(event)">Quittieren</button>
    <a x-show="event.recording" :href="event.recording ? recordingUrl(event) : '#'" class="text-sm text-accent hover:underline"
       x-text="event.recording?.status === 'available' ? 'Aufnahme ansehen' : 'Aufnahme anfordern'"></a>
    <span x-show="!event.recording" class="text-xs text-faint" x-text="event.recording_key ? 'Aufnahme noch nicht gemeldet' : 'Ohne Aufnahme'"></span>
</div>
