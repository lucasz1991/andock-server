<!doctype html>
<html lang="de">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Andock Control Plane</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-950 text-slate-100 flex items-center justify-center p-6">
<main class="w-full max-w-md rounded-3xl border border-slate-800 bg-slate-900 p-8 shadow-2xl">
    <p class="text-xs font-semibold uppercase tracking-[.25em] text-cyan-300">ANDOCK / CONTROL PLANE</p>
    <h1 class="mt-5 text-3xl font-semibold">Standorte im Blick.</h1>
    <p class="mt-3 text-sm leading-6 text-slate-400">Lokaler Agent, Status, Befehle und optionale zentrale Aufnahmen.</p>
    <form method="post" action="{{ route('login.submit') }}" class="mt-8 space-y-4">
        @csrf
        <label class="block text-sm text-slate-300">Admin-Token<input name="token" type="password" required autofocus class="mt-2 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 outline-none focus:border-cyan-300"></label>
        @error('token')<p class="text-sm text-rose-300">{{ $message }}</p>@enderror
        <button class="w-full rounded-xl bg-cyan-300 px-4 py-3 font-semibold text-slate-950 hover:bg-cyan-200">Dashboard öffnen</button>
    </form>
</main>
</body>
</html>
