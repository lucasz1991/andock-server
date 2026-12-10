@php($dot = 'flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-accent/15 text-xs font-semibold text-accent')
<x-layout :page="$page" :user="$user" title="Geräte">
    <div class="space-y-6">
        {{-- Without the app file on the server the code is the way that is left, so it starts open. --}}
        <section class="card" x-data="{ byCode: @js(!$app) }">
            <h2 class="font-semibold">Handy direkt verbinden</h2>
            <p class="mt-1 max-w-2xl text-sm text-muted">Mit der App „Andock Mobil“ meldet sich ein Handy selbst beim Server – auch über mobile Daten und ohne Rechner. Du brauchst dafür nur dieses Konto, keinen Code.</p>

            @if ($app)
                <ol class="mt-4 space-y-3">
                    <li class="flex gap-3 rounded-xl border border-hair bg-ground/60 p-4">
                        <span class="{{ $dot }}" aria-hidden="true">1</span>
                        <div class="min-w-0 flex-1">
                            <h3 class="font-medium">App laden</h3>
                            <div class="mt-3 flex flex-wrap items-start gap-x-10 gap-y-4">
                                <div class="min-w-0 max-w-md">
                                    <a class="btn btn-primary" href="{{ route('app.download') }}">Andock Mobil laden</a>
                                    <p class="mt-2 text-xs text-muted">@if ($app['version'])Version {{ $app['version'] }} · @endif{{ number_format($app['bytes'] / 1048576, 1, ',', '.') }} MB · für Android</p>
                                    <p class="mt-2 text-sm text-muted">Öffne danach die geladene Datei. Android fragt beim ersten Mal, ob dein Browser Apps installieren darf – erlaube es einmal.</p>
                                </div>
                                {{-- On a computer the file is of little use; the code brings this page to the phone. --}}
                                <div class="hidden items-center gap-4 md:flex">
                                    <div class="aspect-square w-32 shrink-0 overflow-hidden rounded-lg bg-white p-1" x-html="qrSvg(@js($server.'/app'))" role="img" aria-label="QR-Code, der diese Seite auf dem Handy öffnet"></div>
                                    <div class="max-w-56 text-sm text-muted">
                                        <p class="font-medium text-ink">Oder am Handy öffnen</p>
                                        <p class="mt-1">Scanne den Code mit der Kamera des Handys, melde dich an und lade die App dort.</p>
                                        <p class="mt-2 text-xs wrap-anywhere select-all">{{ $server }}/app</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </li>
                    <li class="flex gap-3 rounded-xl border border-hair bg-ground/60 p-4">
                        <span class="{{ $dot }}" aria-hidden="true">2</span>
                        <div class="min-w-0 flex-1">
                            <h3 class="font-medium">In der App anmelden</h3>
                            <p class="mt-1 max-w-2xl text-sm text-muted">Öffne „Andock Mobil“ und melde dich mit der E-Mail-Adresse und dem Passwort dieses Kontos an.<span x-show="sites.length > 1" x-cloak> Die App fragt dann, zu welchem Standort das Handy gehört.</span></p>
                            <dl class="mt-3 grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[auto_1fr]">
                                <dt class="text-muted">E-Mail-Adresse</dt><dd class="min-w-0 wrap-anywhere select-all">{{ $user->email }}</dd>
                                <dt class="mt-1 text-muted sm:mt-0">Serveradresse</dt><dd class="min-w-0 wrap-anywhere select-all">{{ $server }}</dd>
                            </dl>
                        </div>
                    </li>
                    <li class="flex gap-3 rounded-xl border border-hair bg-ground/60 p-4">
                        <span class="{{ $dot }}" aria-hidden="true">3</span>
                        <div class="min-w-0 flex-1" aria-live="polite">
                            <h3 class="font-medium">Fertig</h3>
                            <p class="mt-1 text-sm text-muted" x-show="!arrivedPhones.length">Das Handy erscheint nach wenigen Sekunden hier in der Liste.</p>
                            <p class="mt-1 text-sm text-accent" x-show="arrivedPhones.length" x-cloak x-text="arrivedPhones.map((phone) => phone.name).join(', ') + (arrivedPhones.length > 1 ? ' sind' : ' ist') + ' verbunden und meldet sich jetzt direkt beim Server.'"></p>
                        </div>
                    </li>
                </ol>
            @else
                <p class="mt-4 max-w-2xl rounded-xl border border-warn/30 bg-warn/10 px-4 py-3 text-sm text-warn">Die App „Andock Mobil“ liegt auf diesem Server noch nicht zum Laden bereit.</p>
                <p class="mt-3 max-w-2xl text-sm text-muted">Ist sie schon auf dem Handy, meldest du dich darin mit <span class="wrap-anywhere text-ink select-all">{{ $user->email }}</span> und dem Passwort dieses Kontos an (Serveradresse <span class="wrap-anywhere text-ink select-all">{{ $server }}</span>) – oder du koppelst das Handy mit einem Code.</p>
            @endif

            <p class="mt-4 max-w-2xl text-xs text-muted">Hängt das Handy zusätzlich an einem Rechner? Dann koppelst du es auf seiner Geräteseite unter „Verbindung“ mit einem Code. Die Anmeldung in der App erkennt nicht, dass es dasselbe Handy ist, und würde es ein zweites Mal auflisten.</p>

            <div class="mt-4 border-t border-hair pt-4">
                <button type="button" class="btn" x-show="!byCode" @click="byCode = true">Stattdessen mit Code koppeln</button>
                <div x-show="byCode" x-cloak>
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="font-medium">Mit Code koppeln</h3>
                            <p class="mt-1 max-w-2xl text-sm text-muted">Du erzeugst hier einen Code, der zehn Minuten und einmal gilt, und scannst ihn in der App oder tippst ihn dort ein. Das Passwort bleibt dabei vom Handy fern.</p>
                        </div>
                        <div class="flex flex-wrap items-end gap-2">
                            <label class="text-xs text-muted" x-show="sites.length > 1">Standort
                                <select class="field mt-1 block" x-model="pairing.site">
                                    <template x-for="site in sites" :key="site.id"><option :value="site.id" x-text="site.name"></option></template>
                                </select>
                            </label>
                            <button type="button" class="btn {{ $app ? '' : 'btn-primary' }}" :disabled="pairing.busy || !sites.length" @click="startPairing(null)">Kopplungscode erzeugen</button>
                        </div>
                    </div>
                    <p x-show="loaded && !sites.length" class="mt-2 text-xs text-muted">Für einen Code braucht dein Konto einen Standort. Er entsteht, sobald du dich in der App „Andock Mobil“ oder mit Andock an einem Rechner anmeldest.</p>
                    <x-pairing />
                </div>
            </div>

            <ul x-show="directDevices.length" class="mt-4 divide-y divide-hair border-t border-hair">
                <template x-for="device in directDevices" :key="device.id">
                    <x-device-row />
                </template>
            </ul>
        </section>
        <template x-for="agent in agents" :key="agent.id">
            <section class="card">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs text-muted" x-text="agent.site?.name"></p>
                        <h2 class="truncate font-semibold" x-text="agent.name"></h2>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="text-xs text-muted" x-text="'zuletzt gesehen ' + ago(agent.last_seen_at)"></span>
                        <span class="badge" :class="presenceBadge(agent.presence)" x-text="presenceLabel(agent.presence)"></span>
                    </div>
                </div>

                <ul class="mt-3 divide-y divide-hair">
                    <template x-for="device in devicesOf(agent)" :key="device.id">
                        <x-device-row />
                    </template>
                </ul>
                <p x-show="!devicesOf(agent).length" class="mt-3 text-sm text-muted">Dieser Rechner hat noch kein Gerät gemeldet. Schließe ein Handy per USB an oder verbinde es per WLAN.</p>
            </section>
        </template>
        {{-- Below the computers that are already here: without one it follows the phone card, with some it serves the next one. --}}
        <section class="card">
            <h2 class="font-semibold">Andock am Rechner</h2>
            <p class="mt-1 max-w-2xl text-sm text-muted">Anders als die App allein zeichnet Andock am Rechner auf, überwacht und steuert die Handys, die dort per USB oder WLAN angeschlossen sind.</p>
            <x-desktop-steps class="mt-4" :user="$user" :desktop="$desktop" />
            <p class="mt-4 max-w-2xl text-xs text-muted" x-show="agents.length" x-cloak>Für jeden weiteren Rechner wiederholst du die drei Schritte.</p>
        </section>
    </div>
</x-layout>
