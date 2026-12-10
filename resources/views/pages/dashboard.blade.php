<x-layout :page="$page" :user="$user" title="Übersicht">
    <x-slot:actions>
        <button type="button" class="btn hidden md:inline-flex" x-show="cameras.length" @click="wallFullscreen()"><x-icon name="expand" />Wand im Vollbild</button>
    </x-slot:actions>

    {{-- The camera wall. Previews come from the computers at the sites only while this page asks for them (refresh with previews=1). --}}
    <div x-ref="wall" class="flex flex-col gap-3 [&:fullscreen]:overflow-auto [&:fullscreen]:bg-ground [&:fullscreen]:p-6">
        {{-- W1: one status line instead of number cards --}}
        <section class="card hidden flex-wrap items-center gap-x-5 gap-y-2 px-4 py-3 md:flex" aria-label="Stand">
            <p class="flex items-baseline gap-1.5 text-sm text-muted"><b class="text-lg font-semibold text-ink" x-text="wallSummary.online"></b><span x-text="'/ ' + wallSummary.total + ' Kameras online'"></span></p>
            <span class="h-5 w-px bg-hair" aria-hidden="true"></span>
            <p class="flex items-baseline gap-1.5 text-sm text-muted"><b class="text-lg font-semibold text-ink" x-text="wallSummary.watched"></b>überwacht</p>
            <span class="h-5 w-px bg-hair" aria-hidden="true"></span>
            <p class="flex items-baseline gap-1.5 text-sm text-muted"><b class="text-lg font-semibold text-ink" :class="openCount && 'text-danger'" x-text="openCount"></b><span x-text="openCount === 1 ? 'neues Ereignis' : 'neue Ereignisse'"></span></p>
            <span class="h-5 w-px bg-hair" aria-hidden="true" x-show="agents.length"></span>
            <p class="flex items-baseline gap-1.5 text-sm text-muted" x-show="agents.length"><b class="text-lg font-semibold text-ink" x-text="onlineAgents"></b>
                <span x-text="'/ ' + agents.length + ' Rechner online' + (wallSummary.phones ? ' · ' + wallSummary.phones + (wallSummary.phones === 1 ? ' App direkt' : ' Apps direkt') : '')"></span></p>
            <ul class="flex flex-wrap gap-2 lg:ml-auto" x-show="wallProblems.length" aria-label="Braucht Aufmerksamkeit">
                <template x-for="chip in wallProblems" :key="chip.key">
                    <li><a :href="chip.href" class="badge badge-delayed hover:bg-warn/25">
                        <x-icon name="plug-off" x-show="chip.icon === 'plug-off'" /><x-icon name="battery" x-show="chip.icon === 'battery'" /><x-icon name="clock" x-show="chip.icon === 'clock'" />
                        <span class="sr-only" x-text="chip.label ?? ''"></span><span x-text="chip.text"></span></a></li>
                </template>
            </ul>
        </section>

        {{-- Mobile: cameras or events, problems as short notes --}}
        <div class="grid grid-cols-2 gap-1 rounded-xl border border-hair p-1 md:hidden" role="group" aria-label="Ansicht">
            <button type="button" class="rounded-lg px-3 py-2 text-sm" :class="wall.view === 'cameras' ? 'bg-white/10 text-ink' : 'text-muted'" :aria-pressed="String(wall.view === 'cameras')" @click="wall.view = 'cameras'"
                    x-text="'Kameras ' + cameras.length"></button>
            <button type="button" class="rounded-lg px-3 py-2 text-sm" :class="wall.view === 'events' ? 'bg-white/10 text-ink' : 'text-muted'" :aria-pressed="String(wall.view === 'events')" @click="wall.view = 'events'">
                Ereignisse <b class="font-semibold text-danger" x-show="openCount" x-text="openCount + ' neu'"></b></button>
        </div>
        <ul class="flex flex-wrap gap-1.5 md:hidden" x-show="wallProblems.length" aria-label="Braucht Aufmerksamkeit">
            <template x-for="chip in wallProblems" :key="chip.key">
                <li><a :href="chip.href" class="badge badge-delayed">
                    <x-icon name="plug-off" x-show="chip.icon === 'plug-off'" /><x-icon name="battery" x-show="chip.icon === 'battery'" /><x-icon name="clock" x-show="chip.icon === 'clock'" />
                    <span class="sr-only" x-text="chip.label ?? ''"></span><span x-text="chip.text"></span></a></li>
            </template>
        </ul>

        {{-- W2: site filter, activity switch, grid --}}
        <div class="flex flex-wrap items-center gap-2" x-show="cameras.length" :class="wall.view === 'events' && 'max-md:hidden'">
            <div class="flex flex-wrap gap-1.5" role="group" aria-label="Standort" x-show="sites.length > 1">
                <button type="button" class="chip" :class="!wall.site && 'chip-on'" :aria-pressed="String(!wall.site)" @click="wall.site = ''">Alle <span class="text-xs text-faint" x-text="cameras.length"></span></button>
                <template x-for="site in sites" :key="site.id">
                    <button type="button" class="chip" :class="wall.site === String(site.id) && 'chip-on'" :aria-pressed="String(wall.site === String(site.id))" @click="wall.site = String(site.id)">
                        <span x-text="site.name"></span> <span class="text-xs text-faint" x-text="camerasAt(site)"></span></button>
                </template>
            </div>
            <span class="flex-1"></span>
            <button type="button" role="switch" class="inline-flex items-center gap-2 rounded-lg px-1 py-1 text-sm text-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-accent"
                    :aria-checked="String(wall.active)" @click="wall.active = !wall.active"><span class="switch" aria-hidden="true"></span>Nur mit Aktivität</button>
            {{-- M4: on a phone a list of large tiles or two columns of small ones --}}
            <div class="seg md:hidden" role="group" aria-label="Darstellung">
                <button type="button" :aria-pressed="String(wall.mobileGrid !== '2')" @click="setMobileGrid('1')">Liste</button>
                <button type="button" :aria-pressed="String(wall.mobileGrid === '2')" @click="setMobileGrid('2')">2 Spalten</button>
            </div>
            <div class="seg hidden md:inline-flex" role="group" aria-label="Raster">
                <button type="button" :aria-pressed="String(wall.grid === 'auto')" @click="setGrid('auto')">Auto</button>
                <button type="button" :aria-pressed="String(wall.grid === '2')" @click="setGrid('2')">2×2</button>
                <button type="button" :aria-pressed="String(wall.grid === '3')" @click="setGrid('3')">3×3</button>
            </div>
        </div>

        <div class="grid grid-cols-1 items-start gap-4 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="flex min-w-0 flex-col gap-4" :class="wall.view === 'events' && 'max-md:hidden'">
                {{-- W3/W4/W6: tiles --}}
                <div class="grid grid-cols-1 gap-3" :class="gridClass" x-show="wallDevices.length">
                    <template x-for="device in wallDevices" :key="device.id">
                        <article class="tile group @container" tabindex="0" :aria-label="deviceName(device) + ', ' + wallState(device).label"
                                 :class="{ 'tile-event max-md:-order-1': wallState(device).key === 'event', 'tile-offline': wallState(device).key === 'offline' || device.presence === 'offline' }">
                            <template x-if="hasPreview(device)">
                                <img :src="previewUrl(device)" :alt="previewAlt(device)" class="absolute inset-0 size-full object-cover transition-opacity"
                                     :class="['offline', 'waiting'].includes(wallState(device).key) ? 'opacity-25 grayscale' : (previewStale(device) ? 'opacity-50 grayscale-[60%]' : '')"
                                     x-on:error="brokenPreviews[previewUrl(device)] = true">
                            </template>
                            <div class="tile-shade"></div>

                            {{-- Two small columns on a phone: the badge goes below the name, the place line and the connection stay out. --}}
                            <div class="absolute inset-x-3 top-2.5 flex items-start justify-between gap-2" :class="compactTiles && 'max-md:@max-xs:flex-wrap max-md:@max-xs:gap-1'">
                                <div class="min-w-0 [text-shadow:0_1px_2px_rgb(0_0_0/0.6)]">
                                    <p class="truncate text-sm font-semibold" x-text="deviceName(device)"></p>
                                    <p class="truncate text-xs text-ink/75" :class="compactTiles && 'max-md:@max-sm:hidden'" x-text="placeLabel(device)"></p>
                                </div>
                                <x-state-badge />
                            </div>

                            {{-- Never a black box: offline says since when and what to check; a waiting watcher says it comes back by itself;
                                 no preview says whether and when one comes. --}}
                            <div x-show="wallState(device).key === 'offline'" class="absolute inset-x-3 top-11 bottom-2 grid content-center justify-items-center gap-0.5 text-center text-xs text-muted">
                                <x-icon name="plug-off" class="hidden size-6 text-warn @sm:block" />
                                <p class="text-sm font-semibold text-ink" x-text="device.seen_at ? 'Seit ' + since(device.seen_at) + ' keine Verbindung' : 'Noch nie verbunden'"></p>
                                <p :class="compactTiles && 'max-md:@max-xs:hidden'" x-text="(device.preview_at ? lastPictureLabel(device) + ' · ' : '') + offlineHint(device)"></p>
                                <a :href="'/devices/' + device.id + '?tab=connection'" class="relative z-10 text-accent hover:underline" :class="compactTiles && 'max-md:@max-xs:hidden'">Hilfe zur Verbindung</a>
                            </div>
                            <div x-show="wallState(device).key === 'waiting'" class="absolute inset-x-3 top-11 bottom-2 grid content-center justify-items-center gap-0.5 text-center text-xs text-muted">
                                <x-icon name="hourglass" class="hidden size-6 text-warn @sm:block" />
                                <p class="text-sm font-semibold text-ink" :class="compactTiles && 'max-md:@max-xs:hidden'" x-text="monitoringNow(device)?.problem || 'Wartet auf das Handy'"></p>
                                <p :class="compactTiles && 'max-md:@max-xs:hidden'">Andock setzt die Überwachung fort, sobald das Handy zurück ist.</p>
                                <a x-show="device.presence === 'offline'" :href="'/devices/' + device.id + '?tab=connection'" class="relative z-10 text-accent hover:underline" :class="compactTiles && 'max-md:@max-xs:hidden'">Hilfe zur Verbindung</a>
                            </div>
                            <div x-show="!['offline', 'waiting'].includes(wallState(device).key) && !hasPreview(device)" class="absolute inset-x-4 top-11 bottom-9 grid content-center gap-0.5 text-center text-xs text-muted"
                                 :class="compactTiles && 'max-md:@max-xs:hidden'">
                                <p class="text-sm font-semibold text-ink" x-text="previewHint(device).title"></p>
                                <p x-text="previewHint(device).text"></p>
                            </div>

                            {{-- A computer that has gone quiet still holds its last state; say so instead of claiming it is current. --}}
                            <div class="absolute inset-x-3 bottom-2 flex items-center justify-between gap-2" x-show="wallState(device).key !== 'offline'">
                                <span class="pill text-warn" x-show="reportsLate(device)"><x-icon name="clock" /><span class="truncate" x-text="'Meldet sich verzögert · ' + ago(device.seen_at)"></span></span>
                                <span class="pill" x-show="hasPreview(device) && !reportsLate(device)" :class="previewStale(device) && 'text-warn'"><x-icon name="clock" /><span class="truncate" x-text="previewLabel(device)"></span></span>
                                <span class="flex-1"></span>
                                <span class="pill" :class="compactTiles && 'max-md:@max-sm:hidden'"><span x-text="connection(device)"></span>
                                    <span x-show="batteryLevel(device) != null" class="inline-flex items-center gap-1" :class="batteryLow(device) && 'text-warn'"><x-icon name="battery" /><span x-text="batteryLevel(device) + ' %'"></span><span class="sr-only">Akku</span></span></span>
                            </div>

                            {{-- W6: on hover or focus. Live opens the device page; the picture starts only there, on a click.
                                 A tile without the phone keeps its help in view instead. --}}
                            <div x-show="wallState(device).key !== 'offline' && device.presence !== 'offline'" class="absolute inset-0 z-20 grid place-content-center gap-2 bg-black/45 opacity-0 transition-opacity pointer-events-none group-hover:pointer-events-auto group-hover:opacity-100 group-focus-within:pointer-events-auto group-focus-within:opacity-100">
                                <div class="flex flex-wrap justify-center gap-1.5">
                                    <a class="btn btn-primary" :href="'/devices/' + device.id + '?tab=live'" :aria-label="'Live: ' + deviceName(device)"><x-icon name="play" />Live</a>
                                    <button type="button" class="btn bg-core/90" :disabled="!hasPreview(device)" @click="openBig(device)" :aria-label="'Groß: ' + deviceName(device)"><x-icon name="expand" />Groß</button>
                                    <a class="btn bg-core/90" :href="recordingsOf(device)" :aria-label="'Aufnahmen: ' + deviceName(device)"><x-icon name="film" />Aufnahmen</a>
                                </div>
                            </div>
                        </article>
                    </template>
                </div>

                <div x-show="!cameras.length" class="card max-w-2xl">
                    <h2 class="font-semibold">Noch keine Kamera</h2>
                    <p class="mt-1 text-sm text-muted">Schließe ein Handy am Rechner des Standorts an oder melde es mit Andock Mobil direkt an. Unter <a class="text-accent hover:underline" href="{{ route('page', 'devices') }}">Geräte</a> steht, wie es geht.</p>
                </div>
                <div x-show="cameras.length && !wallDevices.length" class="card text-sm text-muted">
                    <p class="text-ink" x-text="wall.active ? 'Gerade keine Kamera mit Aktivität' : 'Keine Kamera an diesem Standort'"></p>
                    <button type="button" class="mt-2 text-accent hover:underline" @click="wall.active = false; wall.site = ''">Alle Kameras zeigen</button>
                </div>

                {{-- W7 --}}
                <x-day-timeline devices="wallDevices" x-show="cameras.length" />

                {{-- W8 --}}
                <section class="card flex flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3 text-sm text-muted" aria-label="Standorte">
                    <template x-for="site in sites" :key="site.id">
                        <p class="flex items-center gap-2">
                            <span class="size-2 rounded-full" :class="siteOnline(site) ? 'bg-accent' : 'bg-faint'" aria-hidden="true"></span>
                            <b class="font-semibold text-ink" x-text="site.name"></b><span x-text="siteSummary(site)"></span>
                        </p>
                    </template>
                    <a href="{{ route('page', 'devices') }}" class="text-accent hover:underline md:ml-auto">Geräte verwalten</a>
                </section>
            </div>

            {{-- W5: open events by level --}}
            <aside class="card p-4" aria-labelledby="rail-title" :class="wall.view !== 'events' && 'max-md:hidden'">
                <div class="flex items-center gap-2">
                    <h2 id="rail-title" class="font-semibold">Ereignisse</h2>
                    <span class="badge" :class="openCount ? 'badge-failed' : 'badge-offline'" x-text="openCount ? openCount + ' neu' : 'keine neuen'"></span>
                </div>
                <div class="mt-3 grid grid-cols-4 gap-1" role="group" aria-label="Stufe">
                    @foreach (['all' => 'Alle', 'alarm' => 'Alarm', 'detected' => 'Erkannt', 'motion' => 'Bewegung'] as $level => $label)
                        <button type="button" class="rounded-lg border border-hair px-1 py-1.5 text-xs whitespace-nowrap focus-visible:outline-2 focus-visible:outline-accent"
                                :class="wall.level === '{{ $level }}' ? 'bg-white/10 text-ink' : 'text-muted hover:text-ink'" :aria-pressed="String(wall.level === '{{ $level }}')" @click="wall.level = '{{ $level }}'">
                            {{ $label }} <b class="font-semibold" x-text="railCounts.{{ $level }}"></b></button>
                    @endforeach
                </div>
                <ul class="mt-2 max-h-[28rem] divide-y divide-hair overflow-y-auto">
                    <template x-for="event in railEvents" :key="event.id">
                        <li class="flex items-start gap-3 py-2.5">
                            <span class="mt-1.5 grid w-3 place-items-center" aria-hidden="true"><span class="mark" :class="'mark-' + eventLevel(event)"></span></span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm"><span class="mr-1 text-[11px] font-bold tracking-wide uppercase" :class="'level-' + eventLevel(event)" x-text="levelLabel(event)"></span>
                                    <span x-text="eventKinds(event)"></span><span class="text-muted" x-show="event.area" x-text="' · ' + event.area"></span></p>
                                <p class="mt-0.5 truncate text-xs text-muted" x-text="recordingDevice(event) + ' · ' + ago(event.started_at) + ' · ' + eventDuration(event)"></p>
                                <a x-show="event.recording" :href="event.recording ? recordingUrl(event) : '#'" class="text-xs text-accent hover:underline">Aufnahme</a>
                            </div>
                            <button type="button" class="btn shrink-0 px-2 py-1 text-xs" :disabled="Boolean(event.acknowledging)" @click="acknowledgeEvent(event)">Quittieren</button>
                        </li>
                    </template>
                </ul>
                <p x-show="!railEvents.length" class="py-3 text-sm text-muted" x-text="wall.level === 'all' ? 'Alles gesehen. Neue Ereignisse erscheinen hier.' : 'Keine neuen Ereignisse dieser Stufe.'"></p>
                <p x-show="openTotal > openEvents.length" class="text-xs text-faint">Es gibt weitere ältere Ereignisse; die Seite Ereignisse zeigt alle.</p>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-hair pt-3 text-sm">
                    {{-- Acknowledging is for everybody and reaches the computers, so it asks once, like "Alle beenden". --}}
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="btn" :disabled="!railEvents.length || wall.acknowledging" @click="open === 'ackAll' ? acknowledgeShown() : (open = 'ackAll')"><x-icon name="check" /><span x-text="acknowledgeShownLabel"></span></button>
                        <button type="button" class="btn" x-show="open === 'ackAll'" @click="open = null">Abbrechen</button>
                    </div>
                    <a href="{{ route('page', 'events') }}" class="text-accent hover:underline">Alle Ereignisse</a>
                    <p x-show="open === 'ackAll'" class="w-full text-xs text-faint">Die Ereignisse gelten dann für alle als quittiert, auch in Andock auf den Rechnern.</p>
                </div>
            </aside>
        </div>
    </div>

    {{-- "Groß": the preview in large; the native dialog brings focus handling and Esc. --}}
    <dialog x-ref="bigPreview" class="m-auto w-[min(96vw,80rem)] rounded-2xl border border-hair bg-core p-0 text-ink backdrop:bg-black/80" @close="wall.big = null" aria-labelledby="big-title">
        <div class="flex items-center justify-between gap-3 px-4 py-3">
            <div class="min-w-0">
                <h2 id="big-title" class="truncate font-semibold" x-text="bigDevice ? deviceName(bigDevice) : 'Kamera'"></h2>
                <p class="text-xs text-muted" x-show="bigDevice" x-text="bigDevice ? placeLabel(bigDevice) + ' · ' + previewLabel(bigDevice) : ''"></p>
            </div>
            <div class="flex gap-2">
                <a class="btn btn-primary" x-show="bigDevice" :href="bigDevice ? '/devices/' + bigDevice.id + '?tab=live' : '#'"><x-icon name="play" />Live</a>
                <button type="button" class="btn" x-show="bigDevice && hasPreview(bigDevice)" @click="bigFullscreen()"><x-icon name="expand" />Vollbild</button>
                <button type="button" class="btn" @click="$refs.bigPreview.close()" aria-label="Schließen"><x-icon name="close" /></button>
            </div>
        </div>
        <template x-if="bigDevice && hasPreview(bigDevice)">
            <img x-ref="bigImage" :src="previewUrl(bigDevice)" :alt="previewAlt(bigDevice)" class="block max-h-[80vh] w-full bg-ground object-contain" :class="previewStale(bigDevice) && 'opacity-60'">
        </template>
        <p x-show="!bigDevice || !hasPreview(bigDevice)" class="px-4 pb-4 text-sm text-muted">Für diese Kamera gibt es gerade keine Vorschau.</p>
    </dialog>
</x-layout>
