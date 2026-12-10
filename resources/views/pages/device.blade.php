@php($tabs = ['data' => 'Daten', 'live' => 'Live', 'monitoring' => 'Überwachung', 'cameras' => 'Kameras', 'pictures' => 'Bilder', 'history' => 'Verlauf', 'connection' => 'Verbindung'])
<x-layout :page="$page" active="devices" :user="$user" :device="$device->id" :title="$device->name ?: ($device->model ?: $device->device_id)">
    <x-slot:heading>
        <p class="text-xs text-muted"><a href="{{ route('page', 'devices') }}" class="hover:text-ink hover:underline">Geräte</a>
            <span x-show="device" x-cloak> › <span x-text="device?.site?.name"></span> › <span x-text="device?.agent?.kind === 'phone' ? 'Direkt verbunden' : device?.agent?.name"></span></span></p>
    </x-slot:heading>

    <template x-if="device">
        <div>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2 text-sm text-muted">
                    <span class="badge" :class="presenceBadge(device.presence)" x-text="device.presence === 'offline' ? 'Nicht verbunden' : presenceLabel(device.presence)"></span>
                    <span x-text="device.model || ''"></span><span>·</span><span x-text="connection(device)"></span><span>·</span><span x-text="'gemeldet ' + ago(device.seen_at)"></span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary" :disabled="Boolean(blocked(device, 'device_info') || sending[device.id + ':device_info'])" @click="refreshData(device)">Daten aktualisieren</button>
                    <button type="button" class="btn" :disabled="Boolean(blocked(device, 'list_cameras') || sending[device.id + ':list_cameras'])" :title="blocked(device, 'list_cameras')" @click="send(device, 'list_cameras')">Kameras abfragen</button>
                    <button type="button" class="btn" :disabled="Boolean(blocked(device, 'screenshot') || sending[device.id + ':screenshot'])" :title="blocked(device, 'screenshot')" @click="send(device, 'screenshot')">Screenshot</button>
                </div>
            </div>
            <p x-show="blocked(device, 'device_info')" class="mt-2 text-xs text-faint" x-text="blocked(device, 'device_info') + ' Du siehst den zuletzt gemeldeten Stand.'"></p>

            <template x-if="deviceCommands[0] && ['Eingereiht', 'Abgeholt'].includes(commandState(deviceCommands[0]).label)">
                <div class="mt-4 rounded-xl border border-hair bg-core px-4" x-data="{ get command() { return deviceCommands[0] } }"><x-command-row /></div>
            </template>

            <div class="mt-6 flex gap-1 overflow-x-auto overflow-y-hidden border-b border-hair" role="tablist" aria-label="Bereiche des Geräts">
                @foreach ($tabs as $key => $label)
                    <button type="button" role="tab" :aria-selected="tab === '{{ $key }}'" @click="tab = '{{ $key }}'"
                            class="-mb-px border-b-2 px-3 py-2 text-sm whitespace-nowrap"
                            :class="tab === '{{ $key }}' ? 'border-accent text-ink' : 'border-transparent text-muted hover:text-ink'">{{ $label }}</button>
                @endforeach
            </div>

            {{-- Daten: same tiles as the "Daten" panel of the desktop client --}}
            <section x-show="tab === 'data'" class="mt-6" role="tabpanel">
                <div x-show="!device.info" class="card max-w-xl">
                    <h2 class="font-semibold">Rufe die Gerätedaten ab</h2>
                    <p class="mt-1 text-sm text-muted">Akku, Speicher und Systemdaten erscheinen hier, sobald der Rechner am Standort sie gemeldet hat.</p>
                </div>
                <div x-show="device.info" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <article class="card">
                        <p class="text-sm text-muted">Akku</p>
                        <p class="mt-2 text-3xl font-semibold" :class="battery(device).level != null && battery(device).level <= 15 ? 'text-danger' : ''" x-text="battery(device).level != null ? battery(device).level + ' %' : '–'"></p>
                        <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full" :class="battery(device).level <= 15 ? 'bg-danger' : 'bg-accent'" :style="'width:' + (battery(device).level ?? 0) + '%'"></div></div>
                        <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-xs">
                            <dt class="text-muted">Zustand</dt><dd x-text="battery(device).status ? battery(device).status + ' (' + battery(device).source + ')' : '–'"></dd>
                            <dt class="text-muted">Temperatur</dt><dd x-text="battery(device).temperature != null ? number(battery(device).temperature, 1) + ' °C' : '–'"></dd>
                            <dt class="text-muted">Spannung</dt><dd x-text="battery(device).voltage != null ? number(battery(device).voltage, 2) + ' V' : '–'"></dd>
                            <dt class="text-muted">Gesundheit</dt><dd x-text="battery(device).health ?? '–'"></dd>
                        </dl>
                    </article>
                    <article class="card">
                        <p class="text-sm text-muted">Speicher</p>
                        <p class="mt-2 text-3xl font-semibold" x-text="device.info?.storage?.total_gb ? usage(device.info.storage.used_gb, device.info.storage.total_gb) + ' %' : '–'"></p>
                        <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full bg-accent" :style="'width:' + usage(device.info?.storage?.used_gb, device.info?.storage?.total_gb) + '%'"></div></div>
                        <p class="mt-3 text-xs text-muted" x-show="device.info?.storage?.total_gb" x-text="number(device.info?.storage?.used_gb ?? 0, 1) + ' von ' + number(device.info?.storage?.total_gb ?? 0, 1) + ' GB belegt'"></p>
                    </article>
                    <article class="card">
                        <p class="text-sm text-muted">Arbeitsspeicher</p>
                        <p class="mt-2 text-3xl font-semibold" x-text="device.info?.memory?.total_mb ? usage(memoryUsed(device.info), device.info.memory.total_mb) + ' %' : '–'"></p>
                        <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full bg-accent" :style="'width:' + usage(memoryUsed(device.info), device.info?.memory?.total_mb) + '%'"></div></div>
                        <p class="mt-3 text-xs text-muted" x-show="device.info?.memory?.total_mb" x-text="number(memoryUsed(device.info) / 1024, 1) + ' von ' + number((device.info?.memory?.total_mb ?? 0) / 1024, 1) + ' GB belegt'"></p>
                    </article>
                    <article class="card">
                        <p class="text-sm text-muted">System</p>
                        <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
                            <dt class="text-muted">Android</dt><dd x-text="device.info?.android || '–'"></dd>
                            <dt class="text-muted">Display</dt><dd x-text="device.info?.screen?.size ? device.info.screen.size.replace('x', ' × ') + (device.info.screen.on ? ' · an' : ' · aus') : '–'"></dd>
                            <dt class="text-muted">CPU</dt><dd x-text="cpuTemperature(device.info)"></dd>
                            <dt class="text-muted">Laufzeit</dt><dd x-text="device.info?.uptime_h != null ? number(device.info.uptime_h, 1) + ' h' : '–'"></dd>
                            <dt class="text-muted">IP</dt><dd x-text="device.info?.wifi_ip ?? '–'"></dd>
                        </dl>
                    </article>
                </div>
                <p x-show="device.info" class="mt-3 text-xs text-muted" x-text="'Stand ' + ago(device.info_at) + ' (' + dateTime(device.info_at) + ')'"></p>

                <h2 class="mt-8 font-semibold">Sensoren</h2>
                <div x-show="sensorTiles().length" class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
                    <template x-for="tile in sensorTiles()" :key="tile.label">
                        <article class="card">
                            <p class="text-sm text-muted" x-text="tile.label"></p>
                            <p class="mt-2 text-xl font-semibold" x-text="tile.value"></p>
                            <p class="mt-1 text-xs text-muted" x-text="tile.note ?? ''"></p>
                        </article>
                    </template>
                </div>
                <p x-show="sensorTiles().length" class="mt-3 text-xs text-muted" x-text="'Stand ' + ago(device.sensors_at)"></p>
                <p x-show="!sensorTiles().length" class="mt-2 max-w-xl text-sm text-muted">Lage, Kompass, Licht und Luftdruck kommen vom Sensor-Modul auf dem Handy. Es wird in Andock am Standort gekoppelt; danach liefert „Daten aktualisieren“ auch diese Werte.</p>
            </section>

            {{-- Überwachung: state, rules and triggers of the event recording that runs in Andock at the site --}}
            <section x-show="tab === 'live'" x-cloak class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]" role="tabpanel">
                <div>
                    <div class="relative flex aspect-video items-center justify-center overflow-hidden rounded-xl border border-hair bg-ground">
                        <video x-ref="liveVideo" x-show="live.state === 'connected' || live.state === 'interrupted'" class="size-full object-contain" autoplay muted playsinline aria-label="Livebild der Kamera"></video>
                        <div x-show="live.state !== 'connected' && live.state !== 'interrupted'" class="max-w-sm p-6 text-center text-sm text-muted">
                            <template x-if="live.state === 'idle'">
                                <div>
                                    <p class="text-ink">Sieh dir die Kamera des Handys live an</p>
                                    <p class="mt-1" x-text="routeFor(device, 'live_start')?.kind === 'phone' ? 'Das Handy startet seine Rückkamera und schickt das Bild direkt an diesen Browser. Über mobile Daten läuft es sparsam in kleiner Auflösung.' : 'Der Rechner am Standort startet die Rückkamera und schickt das Bild direkt an diesen Browser.'"></p>
                                </div>
                            </template>
                            <template x-if="live.state === 'failed'">
                                <div>
                                    <p class="text-ink">Das Livebild ließ sich nicht starten</p>
                                    <p class="mt-1" x-text="live.error"></p>
                                </div>
                            </template>
                            <p x-show="liveActive" class="text-ink" aria-live="polite"><span x-text="liveLabel()"></span> …</p>
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <button type="button" class="btn btn-primary" x-show="!liveActive" :disabled="Boolean(liveBlocked())" @click="startLive()" x-text="live.state === 'failed' ? 'Erneut versuchen' : 'Livebild starten'"></button>
                        <button type="button" class="btn" x-show="liveActive" @click="stopLive()">Beenden</button>
                        <button type="button" class="btn" x-show="live.state === 'connected'" @click="liveFullscreen()">Vollbild</button>
                        <button type="button" class="btn" x-show="live.state === 'failed'" :disabled="Boolean(blocked(device, 'screenshot') || sending[device.id + ':screenshot'])" @click="send(device, 'screenshot'); tab = 'pictures'">Stattdessen Screenshot</button>
                        <span x-show="live.state === 'connected' || live.state === 'interrupted'" class="badge" :class="live.state === 'connected' ? 'badge-online' : 'badge-delayed'" x-text="liveLabel()" aria-live="polite"></span>
                    </div>
                    <p x-show="liveBlocked() && !liveActive" class="mt-2 text-xs text-faint" x-text="liveBlocked()"></p>
                    {{-- Kamerasteuerung: nur was der Rechner am Standort für diese Kamera meldet --}}
                    <template x-if="liveControl && (live.state === 'connected' || live.state === 'interrupted')">
                        <div class="mt-4" role="group" aria-label="Kamera steuern">
                            <p x-show="liveControl.read_only" class="text-sm text-muted">Die Kamera wird gerade am Rechner des Standorts gezeigt. Zoom, Objektiv und Licht werden dort eingestellt.</p>
                            <div x-show="!liveControl.read_only" class="flex flex-wrap items-end gap-x-6 gap-y-3">
                                <label x-show="liveControl.cameras.length > 1 && !liveControl.lens_fixed" class="text-xs text-muted">Objektiv
                                    <select class="field mt-1 block" :value="liveControl.camera" @change="liveWish({ camera: $event.target.value })" :disabled="live.state !== 'connected'">
                                        <template x-for="camera in liveControl.cameras" :key="camera.id">
                                            <option :value="camera.id" :selected="camera.id === liveControl.camera" x-text="camera.label || ('Kamera ' + camera.id)"></option>
                                        </template>
                                    </select>
                                </label>
                                <div x-show="liveControl.zoom_max > liveControl.zoom_min" class="min-w-56 flex-1 text-xs text-muted">
                                    <label for="liveZoom">Zoom <span class="tabular-nums text-ink" x-text="liveZoomLabel()"></span></label>
                                    <div class="mt-1 flex items-center gap-2">
                                        <button type="button" class="btn" aria-label="Herauszoomen" :disabled="live.state !== 'connected' || liveControl.zoom <= liveControl.zoom_min" @click="liveZoom(liveControl.zoom * 0.8)">−</button>
                                        <input id="liveZoom" type="range" class="w-full accent-accent" step="0.05" :min="liveControl.zoom_min" :max="liveControl.zoom_max" :value="liveControl.zoom" :disabled="live.state !== 'connected'" @input="liveZoom($event.target.value)">
                                        <button type="button" class="btn" aria-label="Hineinzoomen" :disabled="live.state !== 'connected' || liveControl.zoom >= liveControl.zoom_max" @click="liveZoom(liveControl.zoom * 1.25)">+</button>
                                    </div>
                                </div>
                                <button type="button" class="btn" x-show="liveControl.torch_available" :aria-pressed="String(Boolean(liveControl.torch))" :disabled="live.state !== 'connected'" @click="liveWish({ torch: !liveControl.torch })" x-text="liveControl.torch ? 'Licht aus' : 'Licht an'"></button>
                            </div>
                            <p x-show="liveControl.lens_fixed" class="mt-2 text-xs text-faint">Die Überwachung am Standort nutzt dieselbe Kamera: Zoom und Licht gelten auch für sie und bleiben nach dem Livebild bestehen. Das Objektiv lässt sich währenddessen nicht wechseln.</p>
                            <p x-show="liveNote" class="mt-2 text-xs text-faint" x-text="liveNote" aria-live="polite"></p>
                        </div>
                    </template>
                </div>
                <article class="card self-start text-sm text-muted">
                    <h2 class="font-semibold text-ink">So läuft das Livebild</h2>
                    <ul class="mt-2 list-disc space-y-1.5 pl-4">
                        <li>Das Bild läuft verschlüsselt und direkt zwischen dem Standort und diesem Browser, nicht über den Server. Ist der Rechner nicht erreichbar, liefert es das Handy selbst, sofern es direkt gekoppelt ist.</li>
                        <li>Am Standort zeigt Andock an, dass die Kamera angesehen wird. Dort lässt sich das Livebild auch beenden.</li>
                        <li>Der Aufbau dauert einige Sekunden. Nach 30 Minuten endet das Livebild von selbst.</li>
                        <li x-show="!liveConfig.relay">Lässt ein Netz keine direkte Verbindung zu, kommt kein Bild zustande. Nimm dann einen Screenshot auf.</li>
                        <li x-show="liveConfig.relay">Lässt ein Netz keine direkte Verbindung zu, läuft das Bild über ein Relay. Es bleibt verschlüsselt; das Relay reicht es nur weiter. Die Anzeige unter dem Bild nennt den Weg.</li>
                        <li>Zoom, Objektiv und Licht stellst du unter dem Bild ein. Zeigt das Andock-Fenster am Standort die Kamera schon selbst, wird sie dort gesteuert; läuft nur die Überwachung, stellst du Zoom und Licht auch von hier ein.</li>
                        <li>Ton wird nicht übertragen.</li>
                    </ul>
                </article>
            </section>

            <section x-show="tab === 'monitoring'" x-cloak class="mt-6 space-y-6" role="tabpanel">
                <div class="card">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-2 text-sm"><span class="badge" :class="monitoringState().badge" x-text="monitoringState().label"></span>
                                <span class="text-muted" x-show="device.monitoring_at" x-text="'gemeldet ' + ago(device.monitoring_at)"></span></p>
                            <p class="mt-2 text-sm text-warn" x-show="monitoring?.problem" x-text="monitoring?.problem"></p>
                            <p class="mt-2 text-xs text-muted" x-show="monitoring?.source !== 'app'">Die Überwachung läuft in Andock am Standort: Das Fenster muss dort sichtbar sein und zeigt währenddessen das Kamerabild dieses Geräts. Löst ein Bereich aus, startet die Aufnahme.</p>
                            <p class="mt-2 text-xs text-muted" x-show="monitoring?.source === 'app'" x-cloak>Das Handy überwacht selbst mit Andock Mobil: Bewegung und Personen erkennt es auf dem Gerät und schickt nur dann einen Clip mit Vor- und Nachlauf. Objekte und Gesichter erkennt nur Andock am Rechner.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="btn btn-primary" x-show="!monitoringActive" :disabled="Boolean(blocked(device, 'monitoring_start') || sending[device.id + ':monitoring_start'] || rules?.dirty || rules?.pending)" @click="send(device, 'monitoring_start')">Überwachung starten</button>
                            <button type="button" class="btn" x-show="monitoringActive" :disabled="Boolean(blocked(device, 'monitoring_stop') || sending[device.id + ':monitoring_stop'])" @click="send(device, 'monitoring_stop')">Überwachung beenden</button>
                        </div>
                    </div>
                    <p class="mt-2 text-xs text-faint" x-show="blocked(device, 'monitoring_start')" x-text="blocked(device, 'monitoring_start')"></p>
                    <p class="mt-2 text-xs text-faint" x-show="!blocked(device, 'monitoring_start') && !monitoringActive && (rules?.dirty || rules?.pending)">Sende zuerst die geänderten Regeln.</p>
                </div>

                <template x-if="rules">
                    <div class="card">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <h2 class="font-semibold">Regeln</h2>
                            <span class="text-xs text-muted" x-text="rules.pending ? 'Wird an den Standort gesendet …' : (rules.dirty ? 'Geändert, noch nicht gesendet' : (monitoring ? 'Stand vom Standort' : 'Vorschlag, am Standort noch nichts gespeichert'))"></span>
                        </div>
                        <div class="mt-4 grid gap-6 lg:grid-cols-[14rem_minmax(0,1fr)]">
                            <div>
                                <ul class="space-y-1">
                                    <template x-for="(item, index) in rules.areas" :key="index">
                                        <li><button type="button" class="w-full rounded-lg px-3 py-2 text-left text-sm" :class="index === rules.index ? 'bg-white/10' : 'hover:bg-white/5'" :aria-pressed="index === rules.index" @click="rules.index = index">
                                            <span class="block truncate" x-text="item.name || 'Ohne Namen'"></span><span class="block truncate text-xs text-muted" x-text="areaSummary(item)"></span></button></li>
                                    </template>
                                </ul>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button type="button" class="btn" :disabled="rules.areas.length >= 16" @click="addArea()">Bereich hinzufügen</button>
                                    <button type="button" class="btn" :disabled="rules.areas.length < 2" @click="removeArea()">Entfernen</button>
                                </div>
                            </div>

                            <div class="min-w-0 space-y-4" @input="touchRules()">
                                <div class="flex flex-wrap items-end gap-4">
                                    <label class="min-w-48 flex-1 text-xs text-muted">Name des Bereichs<input class="field mt-1 w-full" maxlength="60" x-model="area.name"></label>
                                    <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" class="size-4 accent-accent" x-model="area.enabled">Bereich überwachen</label>
                                </div>
                                <fieldset>
                                    <legend class="text-xs text-muted">Auslöser</legend>
                                    <div class="mt-1 flex flex-wrap gap-2">
                                        <template x-for="(label, kind) in kinds" :key="kind">
                                            <button type="button" class="btn" :class="area.kinds.includes(kind) && 'border-accent text-accent'" :aria-pressed="area.kinds.includes(kind)" @click="toggleKind(kind)" x-text="label"></button>
                                        </template>
                                    </div>
                                </fieldset>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <label class="text-xs text-muted" x-show="area.kinds.length > 1">Aufnahme starten, wenn
                                        <select class="field mt-1 w-full" x-model="area.combine"><option value="all">alle Auslöser zutreffen</option><option value="any">ein Auslöser zutrifft</option></select>
                                    </label>
                                    <label class="text-xs text-muted">Auslöser prüfen in
                                        <select class="field mt-1 w-full" x-model="area.mode"><option value="full">gesamtem Bild</option><option value="region">Bildbereich</option></select>
                                    </label>
                                    <label class="text-xs text-muted" x-show="area.kinds.some((kind) => kind !== 'motion')">Mindestanzahl je Erkennungsart
                                        <input type="number" class="field mt-1 w-full" min="1" max="50" x-model.number="area.count">
                                    </label>
                                    <label class="text-xs text-muted" x-show="area.kinds.includes('motion')">Veränderter Anteil im Prüfbereich (%)
                                        <input type="number" class="field mt-1 w-full" min="1" max="100" x-model.number="area.motion">
                                    </label>
                                </div>
                                <div x-show="area.mode === 'region'">
                                    <div data-zone-frame class="relative aspect-video w-full max-w-xl touch-none overflow-hidden rounded-lg border border-hair bg-ground select-none">
                                        <template x-for="(item, index) in rules.areas" :key="index">
                                            <div class="contents"><template x-if="index !== rules.index && item.mode === 'region'"><div class="absolute border border-dashed border-white/40" :style="zoneStyle(item.region)"><span class="bg-ground/80 px-1 text-[10px] text-muted" x-text="item.name"></span></div></template></div>
                                        </template>
                                        <div class="absolute cursor-move border-2 border-accent bg-accent/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink" tabindex="0" role="application"
                                             aria-label="Prüfbereich. Pfeiltasten verschieben, Umschalt und Pfeiltasten ändern die Größe."
                                             :style="zoneStyle(area.region)" @pointerdown="dragZone($event, false)" @keydown="nudgeZone($event)">
                                            <span class="absolute -right-1.5 -bottom-1.5 size-4 cursor-nwse-resize rounded-sm border-2 border-accent bg-core" @pointerdown.stop="dragZone($event, true)"></span>
                                        </div>
                                    </div>
                                    <p class="mt-2 text-xs text-muted">Der Rahmen steht für das Kamerabild. Ziehe die Fläche zum Verschieben und die Ecke unten rechts für die Größe. Ein Kamerabild als Hintergrund gibt es hier noch nicht; die genaue Lage prüfst du am Standort.
                                        <button type="button" class="text-accent hover:underline" x-show="area.region.angle" @click="area.region.angle = 0; touchRules()">Gerade ausrichten</button></p>
                                </div>
                                <div class="grid gap-3 border-t border-hair pt-4 sm:grid-cols-2">
                                    <label class="text-xs text-muted">Vorlauf aus dem Kamerapuffer (Sekunden)<input type="number" class="field mt-1 w-full" min="0" max="30" x-model.number="rules.lead"></label>
                                    <label class="text-xs text-muted">Nachlauf ohne Treffer (Sekunden)<input type="number" class="field mt-1 w-full" min="1" max="300" x-model.number="rules.tail"></label>
                                </div>
                            </div>
                        </div>
                        <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-hair pt-4">
                            <button type="button" class="btn btn-primary" :disabled="Boolean(busy || rules.pending || !rules.dirty || rulesProblem() || blocked(device, 'monitoring_config'))" @click="saveRules()">Regeln senden</button>
                            <button type="button" class="btn" x-show="rules.dirty" @click="discardRules()">Verwerfen</button>
                            <p class="text-xs text-warn" x-show="rules.dirty && rulesProblem()" x-text="rulesProblem()"></p>
                            <p class="text-xs text-faint" x-show="rules.dirty && !rulesProblem() && blocked(device, 'monitoring_config')" x-text="blocked(device, 'monitoring_config')"></p>
                        </div>
                    </div>
                </template>

                <div class="card">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-semibold">Letzte Ereignisse</h2>
                        <a href="{{ route('page', 'events') }}" class="text-sm text-accent hover:underline">Alle ansehen</a>
                    </div>
                    <ul class="mt-2 divide-y divide-hair">
                        <template x-for="event in events" :key="event.id"><li><x-event-row /></li></template>
                    </ul>
                    <p x-show="!events.length" class="mt-2 text-sm text-muted">Für dieses Gerät wurde noch kein Ereignis gemeldet.</p>
                </div>
            </section>

            <section x-show="tab === 'cameras'" x-cloak class="mt-6" role="tabpanel">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <template x-for="camera in device.cameras ?? []" :key="camera.id">
                        <article class="card">
                            <p class="font-medium" x-text="cameraTitle(camera)"></p>
                            <p class="mt-1 text-sm text-muted" x-text="cameraFacts(camera)"></p>
                            <p class="mt-2 text-xs text-faint" x-text="'Kamera ' + camera.id + (camera.label ? ' · ' + camera.label : '')"></p>
                        </article>
                    </template>
                </div>
                <p x-show="(device.cameras ?? []).length" class="mt-3 text-xs text-muted" x-text="'Stand ' + ago(device.cameras_at)"></p>
                <div x-show="!(device.cameras ?? []).length" class="card max-w-xl">
                    <h2 class="font-semibold">Frage die Kameras ab</h2>
                    <p class="mt-1 text-sm text-muted">„Kameras abfragen“ listet die Objektive des Handys mit Auflösung und Zoombereich. Das Bild der Kamera siehst du unter „Live“.</p>
                </div>
            </section>

            <section x-show="tab === 'pictures'" x-cloak class="mt-6" role="tabpanel">
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
                    <template x-for="shot in screenshots" :key="shot.id">
                        <a :href="viewUrl(shot.id)" target="_blank" rel="noopener" class="card block p-2 hover:border-white/25">
                            <img :src="viewUrl(shot.id)" :alt="'Screenshot vom ' + dateTime(shot.recorded_at)" loading="lazy" class="aspect-[9/16] w-full rounded-lg bg-ground object-contain">
                            <p class="mt-2 px-1 text-xs text-muted" x-text="dateTime(shot.recorded_at)"></p>
                        </a>
                    </template>
                </div>
                <div x-show="!screenshots.length" class="card max-w-xl">
                    <h2 class="font-semibold">Nimm einen Screenshot auf</h2>
                    <p class="mt-1 text-sm text-muted">„Screenshot“ speichert das aktuelle Bild des Handys am Standort und legt es hier ab.</p>
                </div>
            </section>

            <section x-show="tab === 'history'" x-cloak class="card mt-6" role="tabpanel">
                <div class="divide-y divide-hair">
                    <template x-for="command in deviceCommands" :key="command.id"><x-command-row /></template>
                </div>
                <p x-show="!deviceCommands.length" class="text-sm text-muted">Für dieses Gerät wurde noch keine Aktion gestartet.</p>
            </section>

            <section x-show="tab === 'connection'" x-cloak class="mt-6 grid gap-6 xl:grid-cols-2" role="tabpanel">
                <article class="card">
                    <h2 class="font-semibold">Wege zum Server</h2>
                    <p class="mt-1 text-sm text-muted">Der Weg über den Rechner hat Vorrang, weil nur er aufzeichnen und überwachen kann. Fällt er aus, übernimmt der direkte Weg.</p>
                    <ul class="mt-3 divide-y divide-hair">
                        <template x-for="route in routes(device)" :key="route.id">
                            <li class="py-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-sm" x-text="routeLabel(route)"></p>
                                    <span class="badge" :class="routeState(route).badge" x-text="routeState(route).label"></span>
                                </div>
                                <dl class="mt-2 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 text-xs">
                                    <dt class="text-muted">Zuletzt gemeldet</dt><dd x-text="dateTime(route.seen_at)"></dd>
                                    <dt class="text-muted" x-show="route.serial">Seriennummer</dt><dd x-show="route.serial" class="break-all" x-text="route.serial"></dd>
                                    <dt class="text-muted" x-show="route.host">Adresse</dt><dd x-show="route.host" x-text="route.host"></dd>
                                    <dt class="text-muted" x-show="route.app_version" x-text="route.kind === 'phone' ? 'Andock Mobil' : 'Andock'"></dt><dd x-show="route.app_version" x-text="route.app_version + (route.platform ? ' (' + route.platform + ')' : '')"></dd>
                                    <dt class="text-muted" x-show="route.data_usage">Datenverbrauch</dt><dd x-show="route.data_usage" x-text="megabytesUsed(route.data_usage)"></dd>
                                    <dt class="text-muted" x-show="route.kind === 'computer' && route.presence === 'offline'">Rechner</dt><dd x-show="route.kind === 'computer' && route.presence === 'offline'" x-text="presenceOf(route.agent_seen_at) === 'offline' ? 'nicht erreichbar, zuletzt ' + ago(route.agent_seen_at) : 'erreichbar, das Handy ist dort nicht verbunden'"></dd>
                                </dl>
                                <div x-show="route.kind === 'phone'" class="mt-3">
                                    <button type="button" class="btn" :disabled="busy" @click="open === 'revoke' ? revokeDirect(route) : (open = 'revoke')" x-text="open === 'revoke' ? 'Wirklich widerrufen' : 'Zugang widerrufen'"></button>
                                    <button type="button" class="btn" x-show="open === 'revoke'" @click="open = null">Abbrechen</button>
                                    <p x-show="open === 'revoke'" class="mt-2 text-xs text-faint">Das Handy meldet sich danach nicht mehr direkt, bis du es neu koppelst. Der Weg über den Rechner bleibt.</p>
                                </div>
                            </li>
                        </template>
                    </ul>
                    <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1.5 border-t border-hair pt-3 text-sm">
                        <dt class="text-muted">Standort</dt><dd x-text="device.site?.name ?? '–'"></dd>
                        <dt class="text-muted">Zuletzt gemeldet</dt><dd x-text="dateTime(device.seen_at)"></dd>
                    </dl>
                </article>
                <div class="space-y-6">
                    <article class="card">
                        <h2 class="font-semibold" x-text="directRoute(device) ? 'Handy neu koppeln' : 'Handy direkt verbinden'"></h2>
                        <p class="mt-1 text-sm text-muted">Mit der App „Andock Mobil“ meldet sich das Handy selbst beim Server, auch über mobile Daten. So bleibt es erreichbar, wenn der Rechner aus ist oder das WLAN fehlt. Über den direkten Weg gibt es Gerätedaten, Kameraliste und Livebild, und ab Andock Mobil 0.5 überwacht das Handy selbst: Bewegung und Personen erkennt es auf dem Gerät und schickt nur dann einen Clip mit dem Ereignis.</p>
                        <p class="mt-2 text-sm text-muted">Am einfachsten richtest du es in Andock am Standort ein: Handy anschließen und dort „Direktverbindung einrichten“ wählen. Oder koppel es hier mit einem Code.</p>
                        <button type="button" class="btn btn-primary mt-3" x-show="!pairing.open" :disabled="pairing.busy" @click="startPairing(device)">Kopplungscode erzeugen</button>
                        <x-pairing />
                    </article>
                    <article class="card">
                        <h2 class="font-semibold">Nur über den Rechner am Standort</h2>
                        <p class="mt-1 text-sm text-muted">Diese Funktionen brauchen Andock auf dem Rechner vor Ort.</p>
                        <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-muted">
                            <li>Screenshots, Daueraufnahmen und die Erkennung von Objekten und Gesichtern</li>
                            <li>Bildschirm des Handys, Steuerung mit Maus und Tastatur</li>
                            <li>Handy als Webcam und Mikrofon am PC</li>
                            <li>WLAN-Kopplung und Wechsel zwischen USB und WLAN</li>
                        </ul>
                    </article>
                </div>
            </section>
        </div>
    </template>
</x-layout>
