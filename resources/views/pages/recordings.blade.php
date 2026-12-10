<x-layout :page="$page" :user="$user" title="Aufzeichnungen">
    <section class="card" aria-label="Filter">
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-6">
            <label class="text-xs text-muted">Standort
                <select class="field mt-1 w-full" x-model="filters.site_id" @change="applyFilters('site_id')">
                    <option value="">Alle</option>
                    <template x-for="site in sites" :key="site.id"><option :value="site.id" x-text="site.name"></option></template>
                </select>
            </label>
            <label class="text-xs text-muted">Rechner
                <select class="field mt-1 w-full" x-model="filters.agent_id" @change="applyFilters('agent_id')">
                    <option value="">Alle</option>
                    <template x-for="agent in filterAgents" :key="agent.id"><option :value="agent.id" x-text="agent.name"></option></template>
                </select>
            </label>
            <label class="text-xs text-muted">Gerät
                <select class="field mt-1 w-full" x-model="filters.device_id" @change="applyFilters('device_id')">
                    <option value="">Alle</option>
                    <template x-for="device in filterDevices" :key="device.id"><option :value="deviceKey(device)" x-text="device.name || device.model || device.device_id"></option></template>
                </select>
            </label>
            <label class="text-xs text-muted">Art
                <select class="field mt-1 w-full" x-model="filters.type" @change="applyFilters('type')">
                    <option value="">Alle</option>
                    <option value="video">Videos</option>
                    <option value="image">Bilder</option>
                </select>
            </label>
            <label class="text-xs text-muted">Speicherort
                <select class="field mt-1 w-full" x-model="filters.status" @change="applyFilters('status')">
                    <option value="">Alle</option>
                    <option value="available">Zentral</option>
                    <option value="metadata">Nur am Standort</option>
                    <option value="uploading">Wird übertragen</option>
                </select>
            </label>
            <label class="text-xs text-muted">Tag
                <input type="date" class="field mt-1 w-full" x-model="filters.day" @change="applyFilters('day')">
            </label>
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm text-muted">
            <p><span x-text="recordingsTotal"></span> <span x-text="recordingsTotal === 1 ? 'Aufnahme' : 'Aufnahmen'"></span><span x-show="filtered"> mit diesen Filtern</span></p>
            <button type="button" class="text-accent hover:underline" x-show="filtered" @click="clearFilters()">Filter zurücksetzen</button>
        </div>
    </section>

    <section class="card mt-4" x-show="timelineDay" aria-label="Zeitleiste">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-medium" x-text="timelineLabel"></h2>
            <div class="flex gap-2">
                <button type="button" class="btn" @click="shiftDay(-1)">Tag davor</button>
                <button type="button" class="btn" @click="shiftDay(1)">Tag danach</button>
            </div>
        </div>
        <div class="relative mt-4 h-12 rounded-lg bg-ground">
            @foreach ([25, 50, 75] as $tick)
                <span class="absolute inset-y-0 w-px bg-hair" style="left: {{ $tick }}%"></span>
            @endforeach
            <template x-for="block in timelineBlocks" :key="block.recording.id">
                <button type="button" class="absolute inset-y-1.5 min-w-1.5 rounded-sm"
                        :class="[block.recording.status === 'available' ? 'bg-accent' : 'bg-muted', selectedId === block.recording.id ? 'z-10 outline-2 outline-offset-2 outline-ink' : 'opacity-70 hover:opacity-100']"
                        :style="`left: ${block.left}%; width: ${block.width}%`"
                        :title="time(block.recording.recorded_at) + ' · ' + block.recording.name"
                        :aria-label="time(block.recording.recorded_at) + ' Uhr, ' + block.recording.name"
                        @click="select(block.recording)"></button>
            </template>
        </div>
        <div class="mt-1 flex justify-between text-xs text-faint" aria-hidden="true"><span>0</span><span>6</span><span>12</span><span>18</span><span>24 Uhr</span></div>
        <p class="mt-2 text-xs text-muted" x-show="!filters.day && recordingsPage < recordingsLast">Zeigt die bisher geladenen Aufnahmen dieses Tages. Wähle oben den Tag, um ihn vollständig zu sehen.</p>
        <p class="mt-2 text-xs text-muted" x-show="timelineBlocks.length"><span class="mr-1 inline-block size-2 rounded-sm bg-accent"></span>zentral gespeichert <span class="mr-1 ml-3 inline-block size-2 rounded-sm bg-muted"></span>nur am Standort</p>
    </section>

    <section class="card mt-4" x-show="selected" aria-label="Ausgewählte Aufnahme">
        <template x-if="selected">
            <div class="grid gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <div class="flex min-h-48 items-center justify-center overflow-hidden rounded-lg bg-ground">
                    <template x-if="selected.status === 'available' && !isImage(selected)">
                        <video class="max-h-[70vh] w-full" controls preload="metadata" :src="viewUrl(selected.id)" :key="selected.id"></video>
                    </template>
                    <template x-if="selected.status === 'available' && isImage(selected)">
                        <img class="max-h-[70vh] object-contain" :src="viewUrl(selected.id)" :alt="selected.name">
                    </template>
                    <template x-if="selected.status !== 'available'">
                        <div class="w-full max-w-sm p-6 text-center text-sm text-muted">
                            <p class="text-ink" x-text="selected.status === 'metadata' ? 'Diese Aufnahme liegt nur am Standort' : (selected.status === 'requested' ? 'Wartet auf den Rechner am Standort' : 'Wird übertragen')"></p>
                            <p class="mt-1" x-show="selected.status === 'metadata'">Fordere sie an, um sie hier anzusehen. Der Rechner lädt sie dann hoch.</p>
                            <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-white/10" x-show="selected.status === 'uploading'" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="selected.upload_progress ?? 0">
                                <div class="h-full bg-accent transition-[width]" :style="`width: ${selected.upload_progress ?? 0}%`"></div>
                            </div>
                            <p class="mt-2" x-show="selected.status === 'uploading'" x-text="(selected.upload_progress ?? 0) + ' %'"></p>
                        </div>
                    </template>
                </div>
                <div class="min-w-0">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="min-w-0 text-base font-medium break-words" x-text="selected.name"></h2>
                        <button type="button" class="text-sm text-muted hover:text-ink" @click="select(null)">Schließen</button>
                    </div>
                    <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
                        <dt class="text-muted">Aufgenommen</dt><dd x-text="dateTime(selected.recorded_at)"></dd>
                        <dt class="text-muted" x-show="selected.duration">Dauer</dt><dd x-show="selected.duration" x-text="duration(selected.duration)"></dd>
                        <dt class="text-muted">Standort</dt><dd x-text="selected.site?.name ?? '–'"></dd>
                        <dt class="text-muted">Rechner</dt><dd x-text="selected.agent?.name ?? '–'"></dd>
                        <dt class="text-muted">Gerät</dt><dd class="truncate" x-text="recordingDevice(selected)"></dd>
                        <dt class="text-muted">Größe</dt><dd x-text="megabytes(selected.bytes)"></dd>
                        <dt class="text-muted" x-show="selected.reason">Anlass</dt><dd x-show="selected.reason" x-text="selected.reason"></dd>
                        <dt class="text-muted">Speicherort</dt><dd><span class="badge" :class="recordingState(selected).badge" x-text="recordingStateLabel(selected)"></span></dd>
                    </dl>

                    <div class="mt-5" x-show="selected.status === 'metadata'">
                        <button type="button" class="btn btn-primary" :disabled="Boolean(busy || requestBlocked(selected))" @click="requestRecording(selected)">Anfordern</button>
                        <p class="mt-2 text-xs text-muted" x-show="requestBlocked(selected)" x-text="requestBlocked(selected)"></p>
                    </div>
                    <div class="mt-5 flex flex-wrap gap-2" x-show="selected.status === 'available' && !confirmDelete">
                        <a class="btn" :href="downloadUrl(selected.id)">Herunterladen</a>
                        <button type="button" class="btn text-danger" @click="confirmDelete = true">Löschen</button>
                    </div>
                    <div class="mt-5 rounded-lg border border-danger/30 bg-danger/10 p-3" x-show="confirmDelete" role="alertdialog" aria-label="Aufnahme löschen">
                        <p class="text-sm">Die zentrale Kopie wird endgültig gelöscht und lässt sich nicht wiederherstellen. Liegt die Datei noch am Standort, bleibt sie dort erhalten.</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button type="button" class="btn text-danger" :disabled="busy" @click="deleteRecording(selected)">Endgültig löschen</button>
                            <button type="button" class="btn" @click="confirmDelete = false">Abbrechen</button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </section>

    <section class="card mt-4">
        <ul class="divide-y divide-hair">
            <template x-for="recording in recordings" :key="recording.id">
                <li>
                    <button type="button" class="-mx-2 flex w-[calc(100%+1rem)] flex-wrap items-center justify-between gap-x-6 gap-y-2 rounded-lg px-2 py-3 text-left hover:bg-white/5"
                            :class="selectedId === recording.id && 'bg-white/5'" :aria-pressed="selectedId === recording.id"
                            @click="select(recording); $nextTick(() => window.scrollTo({ top: 0, behavior: 'smooth' }))">
                        <span class="min-w-0">
                            <span class="block truncate text-sm"><span class="badge badge-offline mr-2" x-text="isImage(recording) ? 'Bild' : 'Video'"></span><span x-text="recording.name"></span></span>
                            <span class="mt-1 block text-xs text-muted">
                                <span x-text="dateTime(recording.recorded_at)"></span><span x-show="recording.duration"> · <span x-text="duration(recording.duration)"></span></span> · <span x-text="recording.site?.name ?? '–'"></span> · <span x-text="recording.agent?.name ?? '–'"></span> · <span x-text="recordingDevice(recording)"></span> · <span x-text="megabytes(recording.bytes)"></span>
                            </span>
                        </span>
                        <span class="badge" :class="recordingState(recording).badge" x-text="recordingStateLabel(recording)"></span>
                    </button>
                </li>
            </template>
        </ul>
        <div x-show="!recordings.length && filtered" class="text-sm text-muted">
            <p class="text-ink">Keine Aufnahmen mit diesen Filtern</p>
            <p class="mt-1">Wähle einen anderen Tag oder setze die Filter zurück.</p>
        </div>
        <div x-show="!recordings.length && !filtered" class="text-sm text-muted">
            <p class="text-ink">Noch keine Aufnahmen</p>
            <p class="mt-1">Sobald Andock am Standort aufzeichnet, erscheint das Archiv des Rechners hier und du kannst einzelne Aufnahmen anfordern. Mit „Zentrale Aufnahmen aktivieren“ lädt der Rechner neue Aufnahmen von selbst hoch.</p>
        </div>
        <button type="button" class="btn mt-4" x-show="recordingsPage < recordingsLast" @click="loadRecordings()">Weitere laden</button>
    </section>
</x-layout>
