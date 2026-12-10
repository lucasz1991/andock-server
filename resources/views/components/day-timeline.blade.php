{{-- Today, midnight to midnight: one lane per camera with a mark for each event. `devices` is an Alpine expression. --}}
@props(['devices'])
<section {{ $attributes->merge(['class' => 'card px-4 py-3']) }} aria-labelledby="day-timeline-title">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
        <h2 id="day-timeline-title" class="font-semibold">Heute</h2>
        <p class="text-xs text-muted">Ereignisse je Kamera, 0–24 Uhr</p>
        <p class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted sm:ml-auto">
            <span class="inline-flex items-center gap-1.5"><span class="mark mark-alarm" aria-hidden="true"></span>Alarm</span>
            <span class="inline-flex items-center gap-1.5"><span class="mark mark-detected" aria-hidden="true"></span>Erkannt</span>
            <span class="inline-flex items-center gap-1.5"><span class="mark mark-motion" aria-hidden="true"></span>Bewegung</span>
        </p>
    </div>
    <div class="relative mt-3">
        <template x-for="lane in dayLanes({{ $devices }})" :key="lane.device.id">
            <div class="grid h-6 grid-cols-[6.5rem_minmax(0,1fr)] items-center text-xs text-muted">
                <span class="truncate pr-2" x-text="deviceName(lane.device)"></span>
                <div class="day-track relative h-full border-t border-hair">
                    <template x-for="mark in lane.marks" :key="mark.event.id">
                        <a :href="markUrl(mark.event)" class="day-mark" :style="'left:' + mark.left + '%'" :aria-label="deviceName(lane.device) + ': ' + markLabel(mark.event)" :title="markLabel(mark.event)">
                            <span class="mark" :class="'mark-' + mark.level"></span>
                        </a>
                    </template>
                </div>
            </div>
        </template>
        <div class="pointer-events-none absolute inset-y-0 right-0 left-[6.5rem]" aria-hidden="true">
            <span class="absolute inset-y-0 w-0.5 bg-accent" :style="'left:' + dayNow + '%'"><span class="absolute -top-0.5 left-1.5 text-[10px] text-accent">jetzt</span></span>
        </div>
        <div class="grid grid-cols-[6.5rem_minmax(0,1fr)] text-[11px] text-faint" aria-hidden="true">
            <span></span>
            <div class="relative mt-1 h-4">
                @foreach ([0, 3, 6, 9, 12, 15, 18, 21, 24] as $hour)
                    <span class="absolute whitespace-nowrap {{ $hour === 0 ? '' : ($hour === 24 ? '-translate-x-full' : '-translate-x-1/2') }}" style="left: {{ $hour / 24 * 100 }}%">{{ $hour === 24 ? '24 Uhr' : $hour }}</span>
                @endforeach
            </div>
        </div>
        <p x-show="!dayLanes({{ $devices }}).length" class="py-2 text-sm text-muted">Keine Kamera in dieser Auswahl.</p>
    </div>
</section>
