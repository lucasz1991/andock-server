<x-layout :page="$page" :user="$user" title="Aktivität">
    <section class="card">
        <p class="text-sm text-muted">Die letzten 50 Aktionen. Der Rechner am Standort holt sie über seine ausgehende Verbindung ab; nicht abgeholte Aktionen laufen nach fünf Minuten ab.</p>
        <div class="mt-2 divide-y divide-hair">
            <template x-for="command in commands" :key="command.id">
                <x-command-row />
            </template>
        </div>
        <p x-show="!commands.length" class="mt-3 text-sm text-muted">Starte eine Aktion auf der Seite <a href="{{ route('page', 'devices') }}" class="text-accent hover:underline">Geräte</a>.</p>
    </section>
</x-layout>
