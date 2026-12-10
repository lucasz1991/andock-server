<x-layout :page="$page" :user="$user" title="Ereignisse">
    <section class="card" aria-label="Filter">
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <label class="text-xs text-muted">Standort
                <select class="field mt-1 w-full" x-model="eventFilters.site_id" @change="eventFilters.device_id = ''; loadEvents(true)">
                    <option value="">Alle</option>
                    <template x-for="site in sites" :key="site.id"><option :value="site.id" x-text="site.name"></option></template>
                </select>
            </label>
            <label class="text-xs text-muted">Gerät
                <select class="field mt-1 w-full" x-model="eventFilters.device_id" @change="loadEvents(true)">
                    <option value="">Alle</option>
                    <template x-for="device in eventDevices" :key="device.id"><option :value="device.device_id" x-text="device.name || device.model || device.device_id"></option></template>
                </select>
            </label>
            <label class="text-xs text-muted">Auslöser
                <select class="field mt-1 w-full" x-model="eventFilters.kind" @change="loadEvents(true)">
                    <option value="">Alle</option>
                    <template x-for="(label, kind) in kinds" :key="kind"><option :value="kind" x-text="label"></option></template>
                </select>
            </label>
            <label class="text-xs text-muted">Tag
                <input type="date" class="field mt-1 w-full" x-model="eventFilters.day" @change="loadEvents(true)">
            </label>
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm text-muted">
            <p><span x-text="eventsTotal"></span> <span x-text="eventsTotal === 1 ? 'Ereignis' : 'Ereignisse'"></span><span x-show="eventsFiltered"> mit diesen Filtern</span></p>
            <button type="button" class="text-accent hover:underline" x-show="eventsFiltered" @click="clearEventFilters()">Filter zurücksetzen</button>
        </div>
    </section>

    <section class="card mt-4">
        <ul class="divide-y divide-hair">
            <template x-for="event in events" :key="event.id"><li><x-event-row /></li></template>
        </ul>
        <div x-show="!events.length && eventsFiltered" class="text-sm text-muted">
            <p class="text-ink">Keine Ereignisse mit diesen Filtern</p>
            <p class="mt-1">Wähle einen anderen Tag oder setze die Filter zurück.</p>
        </div>
        <div x-show="!events.length && !eventsFiltered" class="text-sm text-muted">
            <p class="text-ink">Noch keine Ereignisse</p>
            <p class="mt-1">Ein Ereignis entsteht, wenn die Überwachung eines Geräts auslöst und eine Aufnahme startet. Starte die Überwachung auf der Seite eines Geräts im Tab „Überwachung“.</p>
        </div>
        <button type="button" class="btn mt-4" x-show="eventsPage < eventsLast" @click="loadEvents()">Weitere laden</button>
    </section>
</x-layout>
