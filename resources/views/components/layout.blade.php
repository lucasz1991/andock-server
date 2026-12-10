@props(['page', 'title', 'user', 'active' => null, 'device' => null])
@php
    $nav = [
        'dashboard' => ['Übersicht', route('dashboard.view')],
        'monitoring' => ['Überwachung', route('page', 'monitoring')],
        'devices' => ['Geräte', route('page', 'devices')],
        'recordings' => ['Aufzeichnungen', route('page', 'recordings')],
        'events' => ['Ereignisse', route('page', 'events')],
        'activity' => ['Aktivität', route('page', 'activity')],
        'settings' => ['Einstellungen', route('page', 'settings')],
    ];
@endphp
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · Andock</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-ground font-sans text-ink antialiased" x-data="andock(@js($page), @js($device))">
<div class="mx-auto flex min-h-screen max-w-[1400px] flex-col md:flex-row">
    <aside class="flex shrink-0 flex-col border-b border-hair md:w-56 md:border-r md:border-b-0">
        <div class="flex items-center justify-between px-5 pt-5 pb-3 md:pb-6">
            <a href="{{ route('dashboard.view') }}" class="text-lg font-semibold tracking-tight">Andock</a>
            {{-- Counts computers. An account that only has phones would read "0 von 0 online" here although its phone is connected. --}}
            <span class="badge" :class="onlineAgents ? 'badge-online' : 'badge-offline'" x-show="loaded && agents.length" x-cloak
                  x-text="onlineAgents + ' von ' + agents.length + ' online'"></span>
        </div>
        <nav class="flex gap-1 overflow-x-auto px-3 pb-3 md:flex-col md:overflow-visible" aria-label="Hauptnavigation">
            @foreach ($nav as $key => [$label, $url])
                <a href="{{ $url }}" @if ($key === ($active ?? $page)) aria-current="page" @endif
                   class="rounded-lg px-3 py-2 text-sm whitespace-nowrap {{ $key === ($active ?? $page) ? 'bg-white/10 text-ink' : 'text-muted hover:bg-white/5 hover:text-ink' }}">{{ $label }}</a>
            @endforeach
        </nav>
        <div class="mt-auto hidden border-t border-hair p-4 md:block">
            <p class="truncate text-sm">{{ $user->name }}</p>
            <p class="truncate text-xs text-muted">{{ $user->email }}</p>
            <form method="post" action="{{ route('logout') }}" class="mt-3">@csrf
                <button class="btn w-full">Abmelden</button>
            </form>
        </div>
    </aside>

    <main class="min-w-0 flex-1 px-5 py-6 md:px-8">
        <header class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">{{ $heading ?? '' }}<h1 class="text-2xl font-semibold tracking-tight">{{ $title }}</h1></div>
            <div class="flex items-center gap-2">
                {{ $actions ?? '' }}
                <button type="button" class="btn" @click="refresh(); loadRecordings(true); loadEvents(true)">Aktualisieren</button>
                <form method="post" action="{{ route('logout') }}" class="md:hidden">@csrf
                    <button class="btn">Abmelden</button>
                </form>
            </div>
        </header>

        <p x-show="error" x-cloak x-text="error" role="alert" class="mb-4 rounded-xl border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger"></p>
        <p x-show="notice" x-cloak x-text="notice" role="status" class="mb-4 rounded-xl border border-accent/30 bg-accent/10 px-4 py-3 text-sm text-accent"></p>

        <p x-show="!loaded" class="text-sm text-muted">Lädt …</p>

        {{-- An account can start with a computer or with a phone alone. The page "Geräte" is where both get
             connected: it shows from the start and carries the steps for the computer in a card of its own. --}}
        <div class="flex flex-col gap-6">
            @if ($page !== 'devices')
                <section x-show="loaded && !agents.length && !phones.length" x-cloak class="card max-w-2xl">
                    <h2 class="text-lg font-semibold">Verbinde deinen ersten Rechner</h2>
                    <p class="mt-2 text-sm text-muted">Andock auf dem Rechner am Standort meldet die Handys hierher, die dort per USB oder WLAN angeschlossen sind.</p>
                    <x-desktop-steps class="mt-4" :user="$user" />
                    <p class="mt-4 text-sm text-muted">Nur ein Handy, kein Rechner? Unter <a class="text-accent hover:underline" href="{{ route('page', 'devices') }}">Geräte</a> lädst du die App „Andock Mobil“ und meldest das Handy direkt an.</p>
                </section>
            @endif

            <div class="min-w-0" x-show="{{ $page === 'devices' ? 'loaded' : 'loaded && (agents.length || phones.length)' }}" x-cloak>
                {{ $slot }}
            </div>
        </div>
    </main>
</div>
</body>
</html>
