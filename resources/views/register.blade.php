<!doctype html>
<html lang="de">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Konto anlegen · Andock</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-ground text-ink font-sans antialiased flex items-center justify-center p-6">
<main class="w-full max-w-md rounded-3xl border border-hair bg-core p-8">
    <p class="text-sm font-semibold text-accent">Andock</p>
    <h1 class="mt-5 text-3xl font-semibold">Konto anlegen</h1>
    <p class="mt-3 text-sm leading-6 text-muted">Jeder Benutzer sieht nur seine eigenen Standorte, Agenten, Geräte und Aufnahmen.</p>
    <form method="post" action="{{ route('register.submit') }}" class="mt-8 space-y-4">
        @csrf
        <label class="block text-sm text-muted">Name<input name="name" value="{{ old('name') }}" required autofocus class="mt-2 w-full rounded-xl border border-hair bg-ground px-4 py-3 outline-none focus:border-accent"></label>
        <label class="block text-sm text-muted">E-Mail<input name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="mt-2 w-full rounded-xl border border-hair bg-ground px-4 py-3 outline-none focus:border-accent"></label>
        <label class="block text-sm text-muted">Passwort<input name="password" type="password" required minlength="8" autocomplete="new-password" class="mt-2 w-full rounded-xl border border-hair bg-ground px-4 py-3 outline-none focus:border-accent"></label>
        <label class="block text-sm text-muted">Passwort wiederholen<input name="password_confirmation" type="password" required minlength="8" autocomplete="new-password" class="mt-2 w-full rounded-xl border border-hair bg-ground px-4 py-3 outline-none focus:border-accent"></label>
        @if ($errors->any())<div class="space-y-1 text-sm text-danger">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <button class="w-full rounded-xl bg-accent px-4 py-3 font-semibold text-accent-ink hover:bg-accent/85">Konto erstellen</button>
    </form>
    <p class="mt-6 text-sm text-muted">Bereits registriert? <a class="text-accent hover:underline" href="{{ route('login') }}">Anmelden</a></p>
</main>
</body>
</html>
