{{-- One command with its progress and result. Expects an Alpine variable `command` in scope. --}}
<div class="py-3">
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
        <div class="min-w-0">
            <p class="truncate text-sm"><span x-text="commandLabel(command)"></span> <span class="text-muted">· <span x-text="commandDevice(command)"></span></span></p>
            <p class="text-xs text-muted"><span x-text="command.agent?.name ?? ''"></span> · <span x-text="ago(command.created_at)"></span></p>
        </div>
        <div class="flex items-center gap-2">
            <a x-show="command.result?.recording_id" :href="viewUrl(command.result?.recording_id)" target="_blank" rel="noopener" class="text-sm text-accent hover:underline">Ansehen</a>
            <button type="button" class="text-sm text-muted hover:text-ink" x-show="commandResult(command)" @click="open = open === command.id ? null : command.id"
                    :aria-expanded="open === command.id" x-text="open === command.id ? 'Ergebnis ausblenden' : 'Ergebnis'"></button>
            <span class="badge" :class="commandState(command).badge" x-text="commandState(command).label"></span>
        </div>
    </div>
    <pre x-show="open === command.id && commandResult(command)" x-cloak class="mt-3 max-h-80 overflow-auto rounded-lg bg-ground p-3 text-xs whitespace-pre-wrap"
         :class="command.error ? 'text-danger' : 'text-muted'" x-text="commandResult(command)"></pre>
</div>
