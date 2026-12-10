<x-layout :page="$page" :user="$user" title="Überwachung">
    {{-- All phones at once: what is watched, what stands in the way, and today's events. The rules stay on each device page. --}}
    <div class="flex flex-col gap-4">
        <section class="card flex flex-wrap items-center gap-x-6 gap-y-3 px-4 py-3" aria-label="Stand">
            <p class="text-sm text-muted"><b class="text-lg font-semibold text-ink" x-text="wallSummary.watched"></b> <span x-text="'von ' + wallSummary.total + ' Kameras überwacht'"></span></p>
            <p class="text-sm text-muted"><b class="text-lg font-semibold" :class="wallSummary.running ? 'text-danger' : 'text-ink'" x-text="wallSummary.running"></b>
                <span x-text="wallSummary.running === 1 ? 'Ereignis läuft' : 'Ereignisse laufen'"></span></p>
            <p class="text-sm text-muted"><b class="text-lg font-semibold" :class="openAlarms ? 'text-danger' : 'text-ink'" x-text="openAlarms"></b>
                <span x-text="openAlarms === 1 ? 'offener Alarm' : 'offene Alarme'"></span></p>
            <div class="flex flex-wrap items-center gap-2 lg:ml-auto">
                <button type="button" class="btn" :class="startable.length && 'btn-primary'" :disabled="busy || !startable.length" @click="sendAll(startable, 'monitoring_start')"
                        x-text="startable.length ? 'Alle starten (' + startable.length + ')' : 'Alle starten'"></button>
                <button type="button" class="btn" :disabled="busy || !stoppable.length" @click="open === 'stopAll' ? sendAll(stoppable, 'monitoring_stop') : (open = 'stopAll')"
                        x-text="open === 'stopAll' ? 'Wirklich ' + stoppable.length + ' beenden' : 'Alle beenden'"></button>
                <button type="button" class="btn" x-show="open === 'stopAll'" @click="open = null">Abbrechen</button>
            </div>
            <p x-show="open === 'stopAll'" class="w-full text-xs text-faint">Danach nimmt keine dieser Kameras mehr auf, bis du die Überwachung wieder startest.</p>
        </section>

        <div class="grid gap-3 lg:grid-cols-2">
            <template x-for="device in cameras" :key="device.id">
                <article class="card flex gap-4 p-4">
                    <div class="tile w-32 shrink-0 self-start sm:w-40" :class="(wallState(device).key === 'offline' || device.presence === 'offline') && 'tile-offline'">
                        <template x-if="hasPreview(device)">
                            <img :src="previewUrl(device)" :alt="previewAlt(device)" class="absolute inset-0 size-full object-cover"
                                 :class="(['offline', 'waiting'].includes(wallState(device).key) || previewStale(device)) && 'opacity-40 grayscale'" x-on:error="brokenPreviews[previewUrl(device)] = true">
                        </template>
                        <p x-show="!hasPreview(device)" class="absolute inset-0 grid place-items-center px-2 text-center text-[11px] text-muted"
                           x-text="wallState(device).key === 'offline' ? 'Offline' : wallState(device).key === 'waiting' ? 'Wartet auf das Handy' : 'Keine Vorschau'"></p>
                        <span x-show="hasPreview(device)" class="pill absolute bottom-1 left-1 px-1.5 text-[10px]" :class="previewStale(device) && 'text-warn'" x-text="ago(device.preview_at)"></span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0">
                                <a :href="'/devices/' + device.id" class="block truncate font-medium hover:text-accent hover:underline" x-text="deviceName(device)"></a>
                                <p class="truncate text-xs text-muted" x-text="placeLabel(device)"></p>
                            </div>
                            <x-state-badge />
                        </div>
                        <p class="mt-2 text-xs text-warn" x-show="monitoringProblem(device)" x-text="monitoringProblem(device)"></p>
                        <dl class="mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 text-xs">
                            <dt class="text-muted">Regeln</dt><dd x-text="rulesSummary(device)"></dd>
                            <dt class="text-muted">Zuletzt</dt>
                            <dd x-text="lastEvent(device) ? levelLabel(lastEvent(device)) + ' · ' + eventKinds(lastEvent(device)) + ' · ' + ago(lastEvent(device).started_at) : 'Heute kein Ereignis'"></dd>
                            <dt class="text-muted">Heute</dt>
                            <dd class="flex flex-wrap gap-x-3">
                                <template x-for="(label, level) in eventLevels" :key="level">
                                    <span class="inline-flex items-center gap-1.5"><span class="mark" :class="'mark-' + level" aria-hidden="true"></span><span x-text="label + ' ' + dayCounts(device)[level]"></span></span>
                                </template>
                            </dd>
                        </dl>
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <button type="button" class="btn" :class="!blocked(device, 'monitoring_start') && 'btn-primary'" x-show="!monitorActive(device)" :disabled="Boolean(busy || blocked(device, 'monitoring_start') || sending[device.id + ':monitoring_start'])"
                                    :title="blocked(device, 'monitoring_start')" @click="send(device, 'monitoring_start')">Starten</button>
                            <button type="button" class="btn" x-show="monitorActive(device)" :disabled="Boolean(busy || blocked(device, 'monitoring_stop') || sending[device.id + ':monitoring_stop'])"
                                    :title="blocked(device, 'monitoring_stop')" @click="send(device, 'monitoring_stop')">Beenden</button>
                            <a :href="'/devices/' + device.id + '?tab=monitoring'" class="text-sm text-accent hover:underline">Regeln bearbeiten</a>
                        </div>
                    </div>
                </article>
            </template>
        </div>
        <div x-show="!cameras.length" class="card max-w-2xl">
            <h2 class="font-semibold">Noch keine Kamera</h2>
            <p class="mt-1 text-sm text-muted">Die Überwachung läuft in Andock auf dem Rechner am Standort, mit den Handys, die dort angeschlossen sind, oder im Handy selbst mit der App „Andock Mobil“. Unter <a class="text-accent hover:underline" href="{{ route('page', 'devices') }}">Geräte</a> steht, wie du sie verbindest.</p>
        </div>

        <x-day-timeline devices="cameras" x-show="cameras.length" />

        <p class="text-sm text-muted">
            <span x-text="account.notify_events ? 'Bei einem Alarm bekommst du eine Mail.' : 'Mails bei Alarm sind aus.'"></span>
            Das schaltest du unter <a class="text-accent hover:underline" href="{{ route('page', 'settings') }}">Einstellungen</a>.
        </p>
    </div>
</x-layout>
