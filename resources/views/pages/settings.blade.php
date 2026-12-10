<x-layout :page="$page" :user="$user" title="Einstellungen">
    <div class="grid gap-6 xl:grid-cols-2">
        <section class="card">
            <h2 class="font-semibold">Standorte</h2>
            <p class="mt-1 text-sm text-muted">Ein Standort fasst die Rechner eines Ortes zusammen.</p>
            <ul class="mt-3 divide-y divide-hair">
                <template x-for="site in sites" :key="site.id">
                    <li class="py-3">
                        <div x-show="!editing('site', site)" class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm" x-text="site.name"></p>
                                <p class="text-xs text-muted" x-text="site.agents_count + ' Rechner · ' + site.devices_count + ' Geräte · ' + site.recordings_count + ' Aufnahmen'"></p>
                            </div>
                            <button type="button" class="btn" @click="startEdit('site', site)">Umbenennen</button>
                        </div>
                        <form x-show="editing('site', site)" x-cloak @submit.prevent="saveEdit()" class="flex flex-wrap items-end gap-2">
                            <label class="min-w-48 flex-1 text-xs text-muted">Name des Standorts<input class="field mt-1" x-model="edit.name" maxlength="120" required></label>
                            <button class="btn btn-primary">Speichern</button>
                            <button type="button" class="btn" @click="cancelEdit()">Abbrechen</button>
                        </form>
                    </li>
                </template>
            </ul>
        </section>

        <section class="card">
            <h2 class="font-semibold">Rechner</h2>
            <p class="mt-1 text-sm text-muted">Jeder Rechner mit Andock meldet seine Geräte. Trägst du einen neuen Standort ein, wird er angelegt.</p>
            <ul class="mt-3 divide-y divide-hair">
                <template x-for="agent in agents" :key="agent.id">
                    <li class="py-3">
                        <div x-show="!editing('agent', agent)" class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm" x-text="agent.name"></p>
                                <p class="text-xs text-muted">
                                    <span x-text="agent.site?.name"></span> · <span x-text="presenceLabel(agent.presence)"></span>
                                    <span x-show="agent.meta?.app_version" x-text="' · Andock ' + agent.meta?.app_version + ' (' + (agent.meta?.platform ?? '') + ')'"></span>
                                </p>
                            </div>
                            <button type="button" class="btn" @click="startEdit('agent', agent)">Bearbeiten</button>
                        </div>
                        <form x-show="editing('agent', agent)" x-cloak @submit.prevent="saveEdit()" class="flex flex-wrap items-end gap-2">
                            <label class="min-w-40 flex-1 text-xs text-muted">Name des Rechners<input class="field mt-1" x-model="edit.name" maxlength="120" required></label>
                            <label class="min-w-40 flex-1 text-xs text-muted">Standort<input class="field mt-1" x-model="edit.site" maxlength="120" required list="siteNames"></label>
                            <button class="btn btn-primary">Speichern</button>
                            <button type="button" class="btn" @click="cancelEdit()">Abbrechen</button>
                        </form>
                    </li>
                </template>
            </ul>
            <datalist id="siteNames"><template x-for="site in sites" :key="site.id"><option :value="site.name"></option></template></datalist>
        </section>
    </div>

    <section class="card mt-6">
        <h2 class="font-semibold">Erkennung</h2>
        <p class="mt-1 text-sm text-muted">Die Erkennung von Personen, Objekten und Gesichtern läuft auf dem Rechner am Standort und gilt dort für alle Geräte. Personenprofile und die Auswahl einzelner Objektklassen bleiben am Standort.</p>
        <ul class="mt-3 divide-y divide-hair">
            <template x-for="agent in agents" :key="agent.id">
                <li class="py-3">
                    <div x-show="visionEdit.agentId !== agent.id" class="flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm"><span x-text="agent.name"></span> <span class="text-muted">· <span x-text="agent.site?.name"></span></span></p>
                            <p class="text-xs text-muted" x-text="visionBlocked(agent) || visionSummary(agent)"></p>
                        </div>
                        <button type="button" class="btn" :disabled="Boolean(visionBlocked(agent))" @click="startVision(agent)">Einstellen</button>
                    </div>
                    <template x-if="visionEdit.agentId === agent.id">
                        <form @submit.prevent="saveVision(agent)">
                            <p class="text-sm" x-text="agent.name"></p>
                            <div class="mt-3 grid gap-x-6 gap-y-2 sm:grid-cols-2">
                                <template x-for="item in visionSwitches" :key="item.key">
                                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="size-4 accent-accent" x-model="visionEdit.values[item.key]"><span x-text="item.label"></span></label>
                                </template>
                            </div>
                            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                <template x-for="item in visionFields" :key="item.key">
                                    <label class="text-xs text-muted"><span x-text="item.label"></span>
                                        <input type="number" class="field mt-1 w-full" :min="item.min" :max="item.max" required x-model.number="visionEdit.values[item.key]" :disabled="Boolean(item.needs && !visionEdit.values[item.needs])">
                                    </label>
                                </template>
                                <label class="text-xs text-muted">Modell für Personen und Objekte
                                    <select class="field mt-1 w-full" x-model="visionEdit.values.objectModel">
                                        <option value="nanodet">NanoDet (schnell)</option>
                                        <option value="yolox">YOLOX (genauer)</option>
                                    </select>
                                </label>
                            </div>
                            <div class="mt-4 flex flex-wrap gap-2">
                                <button class="btn btn-primary" :disabled="busy">An den Rechner senden</button>
                                <button type="button" class="btn" @click="visionEdit = { agentId: null, values: {} }">Abbrechen</button>
                            </div>
                        </form>
                    </template>
                </li>
            </template>
        </ul>
    </section>

    <section class="card mt-6 max-w-xl">
        <h2 class="font-semibold">Benachrichtigung</h2>
        <label class="mt-3 flex items-start gap-3 text-sm">
            <input type="checkbox" class="mt-0.5 size-4 accent-accent" :checked="account.notify_events" @change="setNotify($event.target.checked)">
            <span>E-Mail bei einem Ereignis an {{ $user->email }}<span class="mt-1 block text-xs text-muted">Je Gerät höchstens eine Mail in 10 Minuten. Die Mail nennt Auslöser, Bereich, Gerät und Zeit, enthält aber kein Bild.</span></span>
        </label>
    </section>

    <section class="card mt-6 max-w-xl">
        <h2 class="font-semibold">Konto</h2>
        <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 text-sm">
            <dt class="text-muted">Name</dt><dd>{{ $user->name }}</dd>
            <dt class="text-muted">E-Mail</dt><dd>{{ $user->email }}</dd>
        </dl>
    </section>
</x-layout>
