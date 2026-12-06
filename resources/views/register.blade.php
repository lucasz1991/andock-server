<!doctype html>
<html lang="de">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Konto anlegen · Andock Control Plane</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-950 text-slate-100 flex items-center justify-center p-6">
<main class="w-full max-w-md rounded-3xl border border-slate-800 bg-slate-900 p-8 shadow-2xl">
    <p class="text-xs font-semibold uppercase tracking-[.25em] text-cyan-300">ANDOCK / CONTROL PLANE</p>
    <h1 class="mt-5 text-3xl font-semibold">Konto anlegen</h1>
    <p class="mt-3 text-sm leading-6 text-slate-400">Jeder Benutzer sieht nur seine eigenen Standorte, Agenten, Geräte und Aufnahmen.</p>
    <form method="post" action="{{ route('register.submit') }}" class="mt-8 space-y-4">
        @csrf
        <label class="block text-sm text-slate-300">Name<input name="name" value="{{ old('name') }}" required autofocus class="mt-2 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 outline-none focus:border-cyan-300"></label>
        <label class="block text-sm text-slate-300">E-Mail<input name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="mt-2 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 outline-none focus:border-cyan-300"></label>
        <label class="block text-sm text-slate-300">Passwort<input name="password" type="password" required minlength="8" autocomplete="new-password" class="mt-2 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 outline-none focus:border-cyan-300"></label>
        <label class="block text-sm text-slate-300">Passwort wiederholen<input name="password_confirmation" type="password" required minlength="8" autocomplete="new-password" class="mt-2 w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3 outline-none focus:border-cyan-300"></label>
        @if ($errors->any())<div class="space-y-1 text-sm text-rose-300">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <button class="w-full rounded-xl bg-cyan-300 px-4 py-3 font-semibold text-slate-950 hover:bg-cyan-200">Konto erstellen</button>
    </form>
    <p class="mt-6 text-sm text-slate-400">Bereits registriert? <a class="text-cyan-300 hover:text-cyan-200" href="{{ route('login') }}">Anmelden</a></p>
</main>
</body>
</html>
