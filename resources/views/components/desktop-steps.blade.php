@props(['user', 'desktop' => null])
@php
    // The layout shows these steps on every page, and no controller hands the installers to all of them.
    $desktop ??= \App\Support\DesktopApp::all();
    $server = \App\Http\Controllers\Api\V1\PairingController::server(request());
    $dot = 'flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-accent/15 text-xs font-semibold text-accent';
    $labels = ['windows' => ['Windows', 'für Windows (64 Bit)'], 'linux' => ['Linux', 'für Debian/Ubuntu (64 Bit)']];
@endphp
{{-- The three steps that bring the desktop app "Andock" onto a computer and the computer into this account. --}}
<ol {{ $attributes->class('space-y-3') }}>
    <li class="flex gap-3 rounded-xl border border-hair bg-ground/60 p-4">
        <span class="{{ $dot }}" aria-hidden="true">1</span>
        <div class="min-w-0 flex-1">
            <h3 class="font-medium">Andock laden</h3>
            @if ($desktop)
                <div class="mt-3 flex flex-wrap items-start gap-x-10 gap-y-4">
                    @foreach ($desktop as $platform => $file)
                        <div class="min-w-0">
                            <a class="btn {{ $loop->first ? 'btn-primary' : '' }}" href="{{ route('app.desktop', $platform) }}">Andock für {{ $labels[$platform][0] }} laden</a>
                            <p class="mt-2 text-xs text-muted">Version {{ $file['version'] }} · {{ number_format($file['bytes'] / 1048576, 1, ',', '.') }} MB · {{ $labels[$platform][1] }}</p>
                        </div>
                    @endforeach
                </div>
                @unless (isset($desktop['windows']))
                    <p class="mt-3 text-xs text-muted">Für Windows liegt auf diesem Server noch kein Installer bereit.</p>
                @endunless
            @else
                <p class="mt-3 max-w-2xl rounded-xl border border-warn/30 bg-warn/10 px-4 py-3 text-sm text-warn">Auf diesem Server liegt noch kein Installer für Andock bereit.</p>
                <p class="mt-2 text-sm text-muted">Ist Andock auf dem Rechner schon installiert, geht es mit Schritt 3 weiter.</p>
            @endif
        </div>
    </li>
    <li class="flex gap-3 rounded-xl border border-hair bg-ground/60 p-4">
        <span class="{{ $dot }}" aria-hidden="true">2</span>
        <div class="min-w-0 flex-1">
            <h3 class="font-medium">Installieren und öffnen</h3>
            @if ($desktop)
                <p class="mt-1 max-w-2xl text-sm text-muted">Öffne die geladene Datei auf dem Rechner am Standort, folge dem Installer und starte danach Andock.</p>
            @else
                {{-- Nothing could be loaded in step 1, so there is no file to open. --}}
                <p class="mt-1 max-w-2xl text-sm text-muted">Installieren kannst du Andock, sobald hier ein Installer bereitliegt. Ist es auf dem Rechner am Standort schon installiert, öffne es dort.</p>
            @endif
            {{-- The Windows installer is not code-signed (the Tauri configuration in src-tauri/ names no certificate). Once it is, this hint goes. --}}
            @isset($desktop['windows'])
                <p class="mt-2 max-w-2xl text-sm text-muted">Der Installer ist nicht signiert. Windows warnt deshalb beim ersten Start womöglich vor einem unbekannten Herausgeber: Klicke dann auf „Weitere Informationen“ und auf „Trotzdem ausführen“.</p>
            @endisset
            @isset($desktop['linux'])
                <p class="mt-2 max-w-2xl text-sm text-muted">Unter Debian oder Ubuntu installierst du das Paket im Ordner des Downloads mit <code class="wrap-anywhere text-ink select-all">sudo apt install ./{{ $desktop['linux']['name'] }}</code></p>
            @endisset
        </div>
    </li>
    <li class="flex gap-3 rounded-xl border border-hair bg-ground/60 p-4">
        <span class="{{ $dot }}" aria-hidden="true">3</span>
        <div class="min-w-0 flex-1">
            <h3 class="font-medium">In Andock anmelden</h3>
            <p class="mt-1 max-w-2xl text-sm text-muted">Wähle in Andock links <strong class="font-medium text-ink">„Control Plane“</strong>, melde dich mit der E-Mail-Adresse und dem Passwort dieses Kontos an und gib Standort und Rechner einen Namen. Der Rechner erscheint danach unter „Geräte“; offene Ports braucht er dafür nicht.</p>
            <dl class="mt-3 grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[auto_1fr]">
                <dt class="text-muted">E-Mail-Adresse</dt><dd class="min-w-0 wrap-anywhere select-all">{{ $user->email }}</dd>
                <dt class="mt-1 text-muted sm:mt-0">Server-URL</dt><dd class="min-w-0 wrap-anywhere select-all">{{ $server }}</dd>
            </dl>
        </div>
    </li>
</ol>
