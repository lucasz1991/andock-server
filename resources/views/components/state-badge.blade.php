{{-- The state of a camera in text, colour and icon. Expects an Alpine variable `device` in scope.
     Dimmed while the computer reports late: the state may already be past. --}}
<span class="state" :class="wallState(device).badge + (reportsLate(device) ? ' opacity-60' : '')">
    @foreach (['record', 'shield', 'warning', 'hourglass', 'eye-off', 'plug-off'] as $icon)
        <x-icon :name="$icon" x-show="wallState(device).icon === '{{ $icon }}'" />
    @endforeach
    <span x-text="wallState(device).label"></span>
</span>
