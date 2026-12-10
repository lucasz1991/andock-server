{{-- One-time code that brings a phone with the app "Andock Mobil" to the server. Uses `pairing` of the page state. --}}
<div x-show="pairing.open" x-cloak class="mt-4 rounded-xl border border-hair bg-ground/60 p-4" aria-live="polite">
    <p x-show="pairing.busy" class="text-sm text-muted">Erzeugt einen Kopplungscode …</p>
    <p x-show="pairing.error" class="text-sm text-danger" x-text="pairing.error"></p>
    <template x-if="pairing.code && !pairingDone">
        <div class="grid gap-5 sm:grid-cols-[auto_1fr]">
            <div class="aspect-square w-44 self-start overflow-hidden rounded-lg bg-white p-1" x-html="pairing.qr" role="img" aria-label="QR-Code zum Koppeln"></div>
            <div class="min-w-0 text-sm">
                <p class="text-xs text-muted">Kopplungscode</p>
                <p class="mt-1 font-mono text-3xl font-semibold tracking-widest text-ink select-all" x-text="pairing.code"></p>
                <p class="mt-1 text-xs" :class="pairing.expiresAt > now ? 'text-muted' : 'text-danger'" x-text="'Gilt einmal · ' + pairingLeft"></p>
                <ol class="mt-3 list-decimal space-y-1 pl-5 text-muted">
                    <li>Öffne auf dem Handy die App „Andock Mobil“. Zeigt sie die Anmeldung, tippe auf „Stattdessen mit Code koppeln“.</li>
                    <li>Tippe auf „QR-Code scannen“ und halte die Kamera auf diesen Code – oder gib Serveradresse und Code von Hand ein.</li>
                    <li>Erlaube Kamera und Benachrichtigungen. Das Handy erscheint hier nach wenigen Sekunden.</li>
                </ol>
                <p class="mt-3 text-xs text-faint">Serveradresse: <span class="select-all text-muted" x-text="pairing.server"></span></p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button type="button" class="btn" :disabled="pairing.busy" @click="startPairing(pairing.target)">Neuen Code erzeugen</button>
                    <button type="button" class="btn" @click="closePairing()">Schließen</button>
                </div>
            </div>
        </div>
    </template>
    <template x-if="pairing.code && pairingDone">
        <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
            <p class="text-ink">Das Handy ist gekoppelt und meldet sich jetzt direkt beim Server.</p>
            <button type="button" class="btn" @click="closePairing()">Fertig</button>
        </div>
    </template>
</div>
