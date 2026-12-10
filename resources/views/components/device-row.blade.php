{{-- One device in a list. Expects `device` in the surrounding Alpine scope. --}}
<li class="py-4">
    <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <a :href="'/devices/' + device.id" class="font-medium hover:text-accent hover:underline" x-text="device.name || device.model || device.device_id"></a>
                <span class="badge" :class="presenceBadge(device.presence)" x-text="device.presence === 'offline' ? 'Nicht verbunden' : presenceLabel(device.presence)"></span>
            </div>
            <p class="mt-1 text-xs text-muted">
                <span x-text="device.model || device.serial || ''"></span> · <span x-text="connection(device)"></span><span x-show="routes(device).length > 1" x-text="' · ' + routes(device).length + ' Wege'"></span> · <span x-text="'gemeldet ' + ago(device.seen_at)"></span><span x-show="device.info?.battery?.level != null" x-text="' · Akku ' + device.info?.battery?.level + ' %'"></span>
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a class="btn" :href="'/devices/' + device.id">Öffnen</a>
            <template x-for="action in actions" :key="action.type">
                <button type="button" class="btn" :disabled="Boolean(blocked(device, action.type) || sending[device.id + ':' + action.type])"
                        :title="blocked(device, action.type)" @click="send(device, action.type)" x-text="action.label"></button>
            </template>
        </div>
    </div>
    <p x-show="blocked(device, 'device_info')" class="mt-2 text-xs text-faint" x-text="blocked(device, 'device_info')"></p>
    <template x-if="lastCommand(device)">
        <div class="mt-3 rounded-xl border border-hair bg-ground/60 px-4" x-data="{ get command() { return lastCommand(device) } }">
            <x-command-row />
        </div>
    </template>
</li>
