import './bootstrap';
import Alpine from 'alpinejs';
import qrcode from 'qrcode-generator';

window.Alpine = Alpine;

const PRESENCE = { online: 'Online', delayed: 'Verzögert', offline: 'Offline' };
const CONNECTIONS = { usb: 'USB', wlan: 'WLAN', host: 'Dieser Rechner', direct: 'Direkt' };
const NETWORKS = { mobile: 'mobile Daten', wifi: 'WLAN', ethernet: 'Kabel', none: 'kein Netz' };
/** What only a computer at the site can do; the phone's own app cannot. */
const COMPUTER_ONLY = 'Das geht nur über den Rechner am Standort. Er ist gerade nicht erreichbar; das Handy meldet sich direkt.';
const ACTIONS = [
    { type: 'device_info', label: 'Status abfragen' },
    { type: 'list_cameras', label: 'Kameras auflisten' },
    { type: 'screenshot', label: 'Screenshot' },
];
const COMMAND_LABELS = {
    device_info: 'Status abfragen',
    sensor_snapshot: 'Sensoren abfragen',
    list_cameras: 'Kameras auflisten',
    screenshot: 'Screenshot',
    upload_recording: 'Aufnahme hochladen',
    monitoring_start: 'Überwachung starten',
    monitoring_stop: 'Überwachung beenden',
    monitoring_config: 'Überwachungsregeln senden',
    vision_config: 'Erkennung einstellen',
    live_start: 'Livebild starten',
    live_stop: 'Livebild beenden',
    wlan_enable: 'Auf WLAN umstellen',
    wlan_connect: 'Per WLAN verbinden',
    wlan_disconnect: 'WLAN trennen',
};
const LIVE_STATES = {
    idle: '',
    preparing: 'Bereitet die Verbindung vor',
    waiting: 'Wartet auf den Rechner am Standort',
    connecting: 'Verbindet',
    connected: 'Verbunden',
    interrupted: 'Unterbrochen, versucht es weiter',
    failed: 'Keine Verbindung',
};
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const RECORDING_STATES = {
    metadata: { label: 'Am Standort', badge: 'badge-offline' },
    requested: { label: 'Angefordert', badge: 'badge-delayed' },
    uploading: { label: 'Überträgt', badge: 'badge-delayed' },
    available: { label: 'Zentral', badge: 'badge-online' },
};
const DAY = 86400000;
const KINDS = { persons: 'Person', objects: 'Objekt', faces: 'Gesicht', motion: 'Bewegung' };
const newArea = (number) => ({ name: `Bereich ${number}`, enabled: true, kinds: ['persons'], combine: 'all', mode: 'full', region: { x: 0.25, y: 0.25, w: 0.5, h: 0.5, angle: 0 }, count: 1, motion: 8 });
/** The vision settings the dashboard edits; everything else the client keeps as it is. */
const VISION_FIELDS = [
    { key: 'personMin', label: 'Person ab Sicherheit (%)', min: 15, max: 95, needs: 'detectPeople' },
    { key: 'objectMin', label: 'Objekt ab Sicherheit (%)', min: 15, max: 95, needs: 'detectObjects' },
    { key: 'faceMin', label: 'Gesicht ab Sicherheit (%)', min: 30, max: 95, needs: 'detectFaces' },
    { key: 'matchMin', label: 'Person wiedererkannt ab (%)', min: 35, max: 95, needs: 'matchProfiles' },
    { key: 'stableHits', label: 'Treffer in Folge bis zur Anzeige', min: 1, max: 6 },
    { key: 'liveInterval', label: 'Abstand der Erkennung (ms)', min: 100, max: 10000 },
];
const VISION_SWITCHES = [
    { key: 'detectPeople', label: 'Personen erkennen' },
    { key: 'detectObjects', label: 'Objekte erkennen' },
    { key: 'detectFaces', label: 'Gesichter erkennen' },
    { key: 'matchProfiles', label: 'Gesichter mit Personenprofilen abgleichen' },
];
const localDay = (value) => {
    const date = new Date(value);
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};
const FACINGS = { back: 'Rückkamera', front: 'Frontkamera', external: 'Externe Kamera' };
const ROLES = { main: 'Hauptkamera', wide: 'Weitwinkel', tele: 'Tele' };
const COMPASS = ['N', 'NO', 'O', 'SO', 'S', 'SW', 'W', 'NW'];
const number = (value, digits = 0) => Number(value).toLocaleString('de-DE', { maximumFractionDigits: digits });
const DEVICE_TABS = ['data', 'live', 'monitoring', 'cameras', 'pictures', 'history', 'connection'];

// ---- camera wall (pages "Übersicht" and "Überwachung") ----
/** One state per phone, in the same words as the overview of the desktop client (src/overview.js). */
const WALL_STATES = {
    event: { key: 'event', label: 'Ereignis läuft', badge: 'state-event', icon: 'record' },
    armed: { key: 'armed', label: 'Überwacht', badge: 'state-armed', icon: 'shield' },
    waiting: { key: 'waiting', label: 'Wartet auf das Handy', badge: 'state-problem', icon: 'hourglass' },
    paused: { key: 'paused', label: 'Pausiert · Zeitplan', badge: 'state-idle', icon: 'hourglass' },
    starting: { key: 'starting', label: 'Startet', badge: 'state-starting', icon: 'hourglass' },
    idle: { key: 'idle', label: 'Nicht überwacht', badge: 'state-idle', icon: 'eye-off' },
    offline: { key: 'offline', label: 'Offline', badge: 'state-idle', icon: 'plug-off' },
};
const EVENT_LEVELS = { alarm: 'Alarm', detected: 'Erkannt', motion: 'Bewegung' };
/** The service keeps a watcher whose camera is away and resumes it on its own; starting and paused ones say so themselves. */
const watcherWaits = (state) => Boolean(state && !state.armed && !state.recording && !state.starting && !state.paused && (state.background || state.problem));
/** Alarms are what the rules call an alarm (older clients send no level); hints split into detections and plain motion. */
const eventLevel = (event) => {
    if (event.level !== 'hint') return 'alarm';
    return (event.kinds ?? []).some((kind) => kind !== 'motion') ? 'detected' : 'motion';
};
/** An event without an end counts as running this long, like eventDuration() says "läuft". */
const RUNNING_MS = 600000;
/** Older previews never look live: the desktop sends one about every 15 s while somebody watches. */
const PREVIEW_STALE_SECONDS = 120;
const GRIDS = ['auto', '2', '3'];
const storedGrid = () => {
    try {
        const saved = localStorage.getItem('andock.grid');
        return GRIDS.includes(saved) ? saved : 'auto';
    } catch {
        return 'auto';
    }
};
/** On a phone: one large tile per row ("Liste") or two small ones. */
const storedMobileGrid = () => {
    try {
        return localStorage.getItem('andock.mobileGrid') === '2' ? '2' : '1';
    } catch {
        return '1';
    }
};

/** Reads the phone's sensor report the same way the desktop client does (src/main.js). */
function sensorTiles(report) {
    const sensors = report?.sensors ?? {};
    const pick = (pattern) => Object.entries(sensors).find(([name]) => pattern.test(name))?.[1]?.values ?? null;
    const tiles = [];

    const gravity = pick(/gravity/i) ?? pick(/accel(?!.*linear)/i);
    if (gravity) {
        const [x, y, z] = gravity;
        const pitch = (Math.atan2(y, Math.hypot(x, z)) * 180) / Math.PI;
        const roll = (Math.atan2(-x, z) * 180) / Math.PI;
        tiles.push({ label: 'Lage', value: `${number(pitch)}° / ${number(roll)}°`, note: 'Neigung / Rollen' });
    }
    const rotation = pick(/^(?!.*game).*rotation vector/i);
    const magnetic = pick(/magnetic/i);
    if (rotation) {
        const [qx, qy, qz, qw0] = rotation;
        const qw = qw0 ?? Math.sqrt(Math.max(0, 1 - qx * qx - qy * qy - qz * qz));
        const yaw = (Math.atan2(2 * (qw * qz + qx * qy), 1 - 2 * (qy * qy + qz * qz)) * 180) / Math.PI;
        const heading = (720 - yaw) % 360;
        tiles.push({ label: 'Kompass', value: `${number(heading)}° ${COMPASS[Math.round(heading / 45) % 8]}` });
    } else if (magnetic) {
        tiles.push({ label: 'Kompass', value: `${number(((Math.atan2(-magnetic[0], magnetic[1]) * 180) / Math.PI + 360) % 360)}°` });
    }
    const light = pick(/lux|light/i);
    if (light) tiles.push({ label: 'Licht', value: number(light[0]), note: 'Lux' });
    const pressure = pick(/barometer|pressure/i);
    if (pressure) tiles.push({ label: 'Luftdruck', value: number(pressure[0], 1), note: 'hPa' });
    const steps = pick(/step counter/i);
    if (steps) tiles.push({ label: 'Schritte', value: number(steps[0]) });
    const near = pick(/^(?!.*(palm|touch)).*proximity/i) ?? pick(/proximity/i);
    if (near) tiles.push({ label: 'Nähe', value: near[0] < 1 ? 'nah' : 'frei' });
    if (report?.wifi && !report.wifi.error && report.wifi.rssi != null) tiles.push({ label: 'WLAN-Signal', value: `${report.wifi.rssi} dBm` });

    return tiles;
}

const COMMAND_STATES = {
    queued: { label: 'Eingereiht', badge: 'badge-delayed' },
    dispatched: { label: 'Abgeholt', badge: 'badge-delayed' },
    succeeded: { label: 'Fertig', badge: 'badge-online' },
    failed: { label: 'Fehlgeschlagen', badge: 'badge-failed' },
    expired: { label: 'Abgelaufen', badge: 'badge-offline' },
};

async function request(method, url, body) {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    if (response.status === 401 || response.status === 419) {
        window.location.assign('/login');
        throw new Error('Deine Sitzung ist abgelaufen.');
    }
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        throw new Error(data.message || 'Die Anfrage ist fehlgeschlagen.');
    }
    return data;
}

/** 'relay' when the picture runs over a TURN server, otherwise 'direct'. */
async function livePath(peer) {
    try {
        const stats = await peer.getStats();
        let pair = null;
        stats.forEach((entry) => { if (entry.type === 'transport' && entry.selectedCandidatePairId) pair = stats.get(entry.selectedCandidatePairId); });
        stats.forEach((entry) => { if (!pair && entry.type === 'candidate-pair' && entry.nominated && entry.state === 'succeeded') pair = entry; });
        const [local, remote] = [stats.get(pair?.localCandidateId), stats.get(pair?.remoteCandidateId)];
        // A path found through the relay may be listed as "prflx"; its relay protocol gives it away.
        return local?.candidateType === 'relay' || local?.relayProtocol || remote?.candidateType === 'relay' ? 'relay' : 'direct';
    } catch {
        return 'direct';
    }
}

Alpine.data('andock', (page, deviceId = null) => ({
    page,
    deviceId,
    device: null,
    deviceCommands: [],
    screenshots: [],
    tab: 'data',
    live: { state: 'idle', error: '', path: '', run: 0, direct: false },
    liveConfig: { ice_servers: [], relay: false, answer_seconds: 45 },
    // what the computer at the site reports about the camera (lenses, zoom, light); null: no control
    liveControl: null,
    liveNote: '',
    actions: ACTIONS,
    loaded: false,
    error: '',
    notice: '',
    sites: [],
    agents: [],
    phones: [],
    // the phones that had a direct access when the page opened; null until the first answer
    knownPhones: null,
    devices: [],
    pairing: { open: false, busy: false, error: '', code: '', link: '', server: '', expiresAt: 0, target: null, site: '', qr: '' },
    commands: [],
    recordings: [],
    recordingsTotal: 0,
    recordingsPage: 0,
    recordingsLast: 1,
    filters: { id: '', site_id: '', agent_id: '', device_id: '', type: '', status: '', day: '' },
    events: [],
    eventsTotal: 0,
    eventsPage: 0,
    eventsLast: 1,
    eventFilters: { site_id: '', device_id: '', kind: '', day: '' },
    // the wall: open events for the rail, today's for the timeline
    openEvents: [],
    openTotal: 0,
    todayEvents: [],
    wall: { site: '', active: false, grid: storedGrid(), mobileGrid: storedMobileGrid(), view: 'cameras', level: 'all', big: null, acknowledging: false },
    brokenPreviews: {},
    eventLevels: EVENT_LEVELS,
    account: { notify_events: false },
    rules: null,
    visionEdit: { agentId: null, values: {} },
    kinds: KINDS,
    visionFields: VISION_FIELDS,
    visionSwitches: VISION_SWITCHES,
    selectedId: null,
    confirmDelete: false,
    busy: false,
    now: Date.now(),
    skew: 0,
    sending: {},
    open: null,
    edit: { kind: null, id: null, name: '', site: '' },
    timer: null,

    init() {
        const params = new URLSearchParams(window.location.search);
        const wanted = params.get('recording');
        if (this.page === 'recordings' && wanted) {
            this.filters.id = wanted;
            this.selectedId = wanted;
        }
        // The wall links here: to one device's recordings, to a tab of the device page, to a day of events.
        if (this.page === 'recordings') {
            for (const key of ['site_id', 'device_id']) if (params.get(key)) this.filters[key] = params.get(key);
        }
        if (this.page === 'device' && DEVICE_TABS.includes(params.get('tab'))) this.tab = params.get('tab');
        if (this.page === 'events' && /^\d{4}-\d{2}-\d{2}$/.test(params.get('day') ?? '')) this.eventFilters.day = params.get('day');
        this.refresh();
        this.loadRecordings(true);
        this.loadEvents(true);
        setInterval(() => { this.now = Date.now(); }, 5000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) this.refresh(); });
        window.addEventListener('pagehide', () => this.livePeer?.close());
    },

    async refresh() {
        clearTimeout(this.timer);
        try {
            // Asking with previews=1 is what makes the computers at the sites send preview images.
            const status = await request('GET', this.watchesPreviews ? '/web-api/status?previews=1' : '/web-api/status');
            this.sites = status.sites ?? [];
            this.agents = status.agents ?? [];
            this.phones = status.phones ?? [];
            this.knownPhones ??= this.phones.map((phone) => phone.id);
            this.devices = status.devices ?? [];
            this.commands = status.commands ?? [];
            this.liveConfig = status.live ?? this.liveConfig;
            this.account = status.account ?? this.account;
            this.skew = Date.parse(status.server_time) - Date.now();
            this.now = Date.now();
            if (this.deviceId) {
                const detail = await request('GET', `/web-api/devices/${this.deviceId}`);
                this.device = detail.device;
                this.deviceCommands = detail.commands ?? [];
                this.screenshots = detail.screenshots ?? [];
                this.syncRules();
            }
            if (this.eventsPage <= 1) await this.loadEvents(true);
            await this.loadWall();
            this.error = '';
            if (this.page === 'recordings' && this.recordingsPage) await this.reloadRecordings();
        } catch (error) {
            this.error = error.message;
        } finally {
            this.loaded = true;
            // Poll faster while a command or a transfer is on its way.
            const waiting = this.commands.some((command) => this.commandState(command).label === 'Eingereiht' || command.status === 'dispatched')
                || (this.page === 'recordings' && this.recordings.some((recording) => ['requested', 'uploading'].includes(recording.status)))
                || Boolean(this.device?.monitoring?.starting || this.rules?.pending)
                || Boolean(this.pairing.code && !this.pairingDone && this.pairing.expiresAt > Date.now());
            if (!document.hidden) this.timer = setTimeout(() => this.refresh(), waiting ? 3000 : 10000);
        }
    },

    async loadRecordings(reset = false) {
        try {
            const next = reset ? 1 : this.recordingsPage + 1;
            const { recordings } = await request('GET', `/web-api/recordings?${this.recordingsQuery()}&page=${next}`);
            this.recordings = reset ? recordings.data : [...this.recordings, ...recordings.data];
            if (this.selectedId && !this.selected) this.select(null);
            this.recordingsTotal = recordings.total;
            this.recordingsPage = recordings.current_page;
            this.recordingsLast = recordings.last_page;
        } catch (error) {
            this.error = error.message;
        }
    },

    // ---- recordings ----
    recordingsQuery() {
        // Elsewhere only files that lie centrally count; the archive page also lists what is still at the site.
        if (this.page !== 'recordings') return 'per_page=6&status=available';
        const query = new URLSearchParams({ per_page: this.filters.day ? 200 : 30 });
        for (const key of ['id', 'site_id', 'agent_id', 'device_id', 'type', 'status']) {
            if (this.filters[key]) query.set(key, this.filters[key]);
        }
        if (this.filters.day) {
            const start = new Date(`${this.filters.day}T00:00:00`);
            query.set('from', start.toISOString());
            query.set('to', new Date(start.getTime() + DAY - 1).toISOString());
        }
        return query.toString();
    },
    /** Reloads what is on screen without losing the pages already opened. */
    async reloadRecordings() {
        try {
            const query = new URLSearchParams(this.recordingsQuery());
            query.set('per_page', Math.min(200, Math.max(Number(query.get('per_page')), this.recordings.length)));
            const { recordings } = await request('GET', `/web-api/recordings?${query}`);
            this.recordings = recordings.data;
            this.recordingsTotal = recordings.total;
            if (this.selectedId && !this.selected) this.select(null);
        } catch (error) {
            this.error = error.message;
        }
    },
    applyFilters(changed) {
        if (changed === 'site_id') this.filters.agent_id = '';
        if (changed !== 'type' && changed !== 'status' && changed !== 'day' && changed !== 'device_id') this.filters.device_id = '';
        this.select(null);
        this.loadRecordings(true);
    },
    get filtered() { return Object.values(this.filters).some(Boolean); },
    clearFilters() {
        this.filters = { id: '', site_id: '', agent_id: '', device_id: '', type: '', status: '', day: '' };
        if (window.location.search) window.history.replaceState(null, '', window.location.pathname);
        this.applyFilters();
    },
    get filterAgents() { return this.agents.filter((agent) => !this.filters.site_id || agent.site_id === Number(this.filters.site_id)); },
    get filterDevices() {
        return this.devices.filter((device) => (this.filters.agent_id ? this.onRoute(device, Number(this.filters.agent_id)) : !this.filters.site_id || device.site_id === Number(this.filters.site_id)));
    },
    /** Recordings name a phone the way its computer does, also while the direct route carries it. */
    deviceKey(device) { return this.routes(device).find((route) => route.kind === 'computer')?.serial || device.serial || device.device_id; },
    /** Recordings and events name their device by the id or serial the computer reported. */
    recordingDevice(item) {
        const device = this.deviceFor(item.agent_id, item.device_id);
        return device ? device.name || device.model || device.device_id : item.device_id || '–';
    },
    recordingState: (recording) => RECORDING_STATES[recording.status] ?? RECORDING_STATES.metadata,
    recordingStateLabel(recording) {
        const label = this.recordingState(recording).label;
        return recording.status === 'uploading' ? `${label} ${recording.upload_progress ?? 0} %` : label;
    },
    duration(seconds) {
        if (!seconds) return '';
        const total = Math.round(seconds);
        return total < 60 ? `${total} s` : `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')} min`;
    },
    get selected() { return this.recordings.find((recording) => recording.id === this.selectedId) ?? null; },
    select(recording) {
        this.selectedId = recording?.id ?? null;
        this.confirmDelete = false;
    },
    /** Empty when the upload can be asked for, otherwise the reason shown to the user. */
    requestBlocked(recording) {
        const agent = this.agents.find((item) => item.id === recording.agent_id);
        if (!agent || agent.presence === 'offline') return 'Der Rechner am Standort ist nicht erreichbar.';
        if (!(agent.capabilities ?? []).includes('upload_recording')) return 'Diese Andock-Version am Standort kann Aufnahmen nicht nachliefern.';
        return '';
    },
    async requestRecording(recording) {
        if (this.busy) return;
        this.busy = true;
        try {
            await request('POST', `/web-api/recordings/${recording.id}/request`);
            await this.refresh();
        } catch (error) {
            this.error = error.message;
        } finally {
            this.busy = false;
        }
    },
    async deleteRecording(recording) {
        if (this.busy) return;
        this.busy = true;
        try {
            await request('DELETE', `/web-api/recordings/${recording.id}`);
            this.select(null);
            this.notice = `„${recording.name}“ wurde gelöscht.`;
            await this.reloadRecordings();
        } catch (error) {
            this.error = error.message;
        } finally {
            this.busy = false;
        }
    },

    // ---- timeline: one day, midnight to midnight ----
    get timelineDay() {
        return this.filters.day || (this.selected ? localDay(this.selected.recorded_at) : this.recordings[0] ? localDay(this.recordings[0].recorded_at) : '');
    },
    get timelineLabel() {
        return this.timelineDay ? new Date(`${this.timelineDay}T12:00:00`).toLocaleDateString('de-DE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : '';
    },
    get timelineBlocks() {
        if (!this.timelineDay) return [];
        const start = new Date(`${this.timelineDay}T00:00:00`).getTime();
        return this.recordings.filter((recording) => localDay(recording.recorded_at) === this.timelineDay).map((recording) => {
            const left = ((Date.parse(recording.recorded_at) - start) / DAY) * 100;
            return { recording, left, width: Math.min(100 - left, ((recording.duration || 0) * 1000 / DAY) * 100) };
        });
    },
    shiftDay(days) {
        const date = new Date(`${this.timelineDay || localDay(Date.now())}T12:00:00`);
        date.setDate(date.getDate() + days);
        this.filters.day = localDay(date);
        this.applyFilters('day');
    },
    time: (iso) => new Date(iso).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }),

    // ---- events ----
    async loadEvents(reset = false) {
        // The overview shows its events in the rail and the timeline (loadWall).
        if (!['events', 'device'].includes(this.page)) return;
        try {
            const query = new URLSearchParams({ per_page: this.page === 'events' ? 30 : 6, page: reset ? 1 : this.eventsPage + 1 });
            if (this.page === 'device') {
                if (!this.device) return;
                // Events come from the computer at the site, whichever route carries the phone right now.
                query.set('site_id', this.device.site_id);
                query.set('device_id', this.device.device_id);
            } else if (this.page === 'events') {
                for (const key of ['site_id', 'device_id', 'kind']) if (this.eventFilters[key]) query.set(key, this.eventFilters[key]);
                if (this.eventFilters.day) {
                    const start = new Date(`${this.eventFilters.day}T00:00:00`);
                    query.set('from', start.toISOString());
                    query.set('to', new Date(start.getTime() + DAY - 1).toISOString());
                }
            }
            const { events } = await request('GET', `/web-api/events?${query}`);
            this.events = reset ? events.data : [...this.events, ...events.data];
            this.eventsTotal = events.total;
            this.eventsPage = events.current_page;
            this.eventsLast = events.last_page;
        } catch (error) {
            this.error = error.message;
        }
    },
    /** Quittiert ein Ereignis; der Rechner am Standort erfährt es über den Befehlskanal. */
    async acknowledgeEvent(event) {
        event.acknowledging = true;
        try {
            const { event: saved } = await request('POST', `/web-api/events/${event.id}/acknowledge`);
            event.acknowledged_at = saved.acknowledged_at;
            // The wall holds the same event in more than one list.
            for (const list of [this.events, this.openEvents, this.todayEvents]) {
                for (const item of list) if (item.id === event.id) item.acknowledged_at = saved.acknowledged_at;
            }
        } catch (error) {
            this.error = error.message;
        } finally {
            event.acknowledging = false;
        }
    },
    get eventsFiltered() { return Object.values(this.eventFilters).some(Boolean); },
    clearEventFilters() {
        this.eventFilters = { site_id: '', device_id: '', kind: '', day: '' };
        this.loadEvents(true);
    },
    get eventDevices() { return this.devices.filter((device) => !this.eventFilters.site_id || device.site_id === Number(this.eventFilters.site_id)); },
    eventKinds: (event) => (event.kinds ?? []).map((kind) => KINDS[kind] ?? kind).join(' und '),
    eventDuration(event) {
        if (!event.ended_at) return this.now + this.skew - Date.parse(event.started_at) < 600000 ? 'läuft' : 'Ende nicht gemeldet';
        return this.duration(Math.max(1, (Date.parse(event.ended_at) - Date.parse(event.started_at)) / 1000));
    },
    recordingUrl: (event) => `/recordings?recording=${event.recording.id}`,

    // ---- monitoring (device page) ----
    get monitoring() { return this.device?.monitoring ?? null; },
    monitoringState() {
        const state = this.monitoring;
        if (state?.recording) return { label: 'Zeichnet auf', badge: 'badge-failed' };
        if (state?.armed) return { label: 'Überwacht', badge: 'badge-online' };
        if (state?.problem) return { label: 'Startet nicht', badge: 'badge-delayed' };
        if (state?.starting || state?.auto) return { label: 'Wird gestartet', badge: 'badge-delayed' };
        return { label: 'Aus', badge: 'badge-offline' };
    },
    get monitoringActive() { return Boolean(this.monitoring?.armed || this.monitoring?.starting || this.monitoring?.auto); },
    /** Shows what the site reported until the user edits; a sent change stays until the site has taken it over. */
    syncRules() {
        if (this.rules?.pending) {
            const command = this.deviceCommands.find((item) => item.id === this.rules.pending);
            const state = command ? this.commandState(command).label : 'Abgelaufen';
            if (state === 'Fertig') this.rules = null;
            else if (state === 'Fehlgeschlagen' || state === 'Abgelaufen') {
                this.rules.pending = null;
                this.error = command?.error || 'Der Rechner am Standort hat die Regeln nicht abgeholt.';
            }
        }
        if (this.rules?.dirty || this.rules?.pending) return;
        const reported = this.monitoring;
        this.rules = {
            areas: JSON.parse(JSON.stringify(reported?.areas?.length ? reported.areas : [newArea(1)])).map((area) => ({ ...newArea(1), ...area, region: { ...newArea(1).region, ...area.region } })),
            lead: reported?.lead ?? 3,
            tail: reported?.tail ?? 5,
            index: Math.min(this.rules?.index ?? 0, Math.max(0, (reported?.areas?.length ?? 1) - 1)),
            dirty: false,
            pending: null,
        };
    },
    get area() { return this.rules?.areas[this.rules.index] ?? null; },
    touchRules() { if (this.rules) this.rules.dirty = true; },
    addArea() {
        this.rules.areas.push({ ...newArea(this.rules.areas.length + 1), mode: 'region' });
        this.rules.index = this.rules.areas.length - 1;
        this.touchRules();
    },
    removeArea() {
        if (this.rules.areas.length < 2) return;
        this.rules.areas.splice(this.rules.index, 1);
        this.rules.index = Math.min(this.rules.index, this.rules.areas.length - 1);
        this.touchRules();
    },
    toggleKind(kind) {
        const kinds = this.area.kinds;
        this.area.kinds = kinds.includes(kind) ? kinds.filter((item) => item !== kind) : Object.keys(KINDS).filter((item) => item === kind || kinds.includes(item));
        this.touchRules();
    },
    areaSummary: (area) => (area.enabled ? area.kinds.map((kind) => KINDS[kind]).join(area.combine === 'all' ? ' + ' : ' / ') || 'Auslöser wählen' : 'Pausiert'),
    discardRules() {
        this.rules = null;
        this.syncRules();
    },
    /** Empty when the rules can be sent, otherwise what is missing. */
    rulesProblem() {
        if (!this.rules) return '';
        const within = (value, min, max) => Number.isInteger(Number(value)) && value !== '' && value >= min && value <= max;
        if (!this.rules.areas.some((area) => area.enabled)) return 'Aktiviere mindestens einen Bereich.';
        for (const area of this.rules.areas) {
            if (!String(area.name).trim()) return 'Gib jedem Bereich einen Namen.';
            if (area.enabled && !area.kinds.length) return `${area.name}: Wähle mindestens einen Auslöser.`;
            if (!within(area.count, 1, 50)) return `${area.name}: Die Mindestanzahl liegt zwischen 1 und 50.`;
            if (!within(area.motion, 1, 100)) return `${area.name}: Der Bewegungsanteil liegt zwischen 1 und 100 %.`;
        }
        if (!within(this.rules.lead, 0, 30)) return 'Der Vorlauf liegt zwischen 0 und 30 Sekunden.';
        if (!within(this.rules.tail, 1, 300)) return 'Der Nachlauf liegt zwischen 1 und 300 Sekunden.';
        return '';
    },
    async saveRules() {
        if (this.busy || this.rulesProblem()) return;
        this.busy = true;
        try {
            const areas = this.rules.areas.map((area) => ({ ...area, name: String(area.name).trim(), count: Number(area.count), motion: Number(area.motion) }));
            const { command } = await request('POST', '/web-api/commands', {
                ...this.address(this.device, 'monitoring_config'), type: 'monitoring_config',
                payload: { areas, lead: Number(this.rules.lead), tail: Number(this.rules.tail) },
            });
            this.rules.pending = command.id;
            this.rules.dirty = false;
            await this.refresh();
        } catch (error) {
            this.error = error.message;
        } finally {
            this.busy = false;
        }
    },
    /** Moves or resizes the check area with the pointer; values are fractions of the camera image. */
    dragZone(event, resize) {
        const frame = event.currentTarget.closest('[data-zone-frame]').getBoundingClientRect();
        if (!frame.width || !frame.height) return;
        const region = this.area.region;
        const start = { ...region, px: event.clientX, py: event.clientY };
        const move = (current) => {
            const dx = (current.clientX - start.px) / frame.width;
            const dy = (current.clientY - start.py) / frame.height;
            if (resize) {
                region.w = Math.min(1 - start.x, Math.max(0.05, start.w + dx));
                region.h = Math.min(1 - start.y, Math.max(0.05, start.h + dy));
            } else {
                region.x = Math.min(1 - start.w, Math.max(0, start.x + dx));
                region.y = Math.min(1 - start.h, Math.max(0, start.y + dy));
            }
            this.touchRules();
        };
        const stop = () => {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', stop);
        };
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', stop);
        event.preventDefault();
    },
    nudgeZone(event) {
        const step = { ArrowLeft: [-0.02, 0], ArrowRight: [0.02, 0], ArrowUp: [0, -0.02], ArrowDown: [0, 0.02] }[event.key];
        if (!step) return;
        const region = this.area.region;
        if (event.shiftKey) {
            region.w = Math.min(1 - region.x, Math.max(0.05, region.w + step[0]));
            region.h = Math.min(1 - region.y, Math.max(0.05, region.h + step[1]));
        } else {
            region.x = Math.min(1 - region.w, Math.max(0, region.x + step[0]));
            region.y = Math.min(1 - region.h, Math.max(0, region.y + step[1]));
        }
        this.touchRules();
        event.preventDefault();
    },
    zoneStyle(region) {
        return `left:${region.x * 100}%;top:${region.y * 100}%;width:${region.w * 100}%;height:${region.h * 100}%;transform:rotate(${region.angle || 0}rad)`;
    },

    // ---- camera wall (pages "Übersicht" and "Überwachung") ----
    get watchesPreviews() { return ['dashboard', 'monitoring'].includes(this.page); },
    /** Open events for the rail and today's events for the timeline, both matched to their device once. */
    async loadWall() {
        if (!this.watchesPreviews) return;
        const midnight = new Date();
        midnight.setHours(0, 0, 0, 0);
        const [open, today] = await Promise.all([
            request('GET', '/web-api/events?open=1&per_page=200'),
            request('GET', `/web-api/events?per_page=200&from=${encodeURIComponent(midnight.toISOString())}`),
        ]);
        for (const event of [...open.events.data, ...today.events.data]) event.deviceRef = this.deviceFor(event.agent_id, event.device_id)?.id ?? null;
        this.openEvents = open.events.data;
        this.openTotal = open.events.total;
        this.todayEvents = today.events.data;
    },
    /** The computer at the site itself is no camera. */
    get cameras() { return this.devices.filter((device) => device.connection !== 'host'); },
    deviceName: (device) => device?.name || device?.model || device?.device_id || '–',
    /** "Zuhause · Büro-PC": the site and the computer that carries the phone, or that it reports by itself. */
    placeLabel(device) {
        const computer = this.routes(device).find((route) => route.kind === 'computer');
        return [device.site?.name, computer ? computer.agent ?? 'Rechner' : 'App direkt'].filter(Boolean).join(' · ');
    },
    /** What the site reports about monitoring, as long as the computer still reports at all; an old report says nothing about now. */
    monitoringNow(device) {
        const state = device?.monitoring;
        return state && this.presenceOf(device.monitoring_at) !== 'offline' ? state : null;
    },
    eventsOf(device, list) { return list.filter((event) => event.deviceRef === device.id); },
    runningEvent(device) {
        const now = this.now + this.skew;
        return [...this.openEvents, ...this.todayEvents].find((event) => event.deviceRef === device.id && !event.ended_at && now - Date.parse(event.started_at) < RUNNING_MS) ?? null;
    },
    wallState(device) {
        const state = this.monitoringNow(device);
        const offline = device.presence === 'offline';
        if (!offline && (state?.recording || this.runningEvent(device))) return WALL_STATES.event;
        // Before offline, as on the desktop: an unplugged phone whose watcher waits comes back watched.
        if (watcherWaits(state)) return WALL_STATES.waiting;
        if (offline) return WALL_STATES.offline;
        if (state?.armed) return WALL_STATES.armed;
        // Older clients send no "paused" and report it as starting.
        if (state?.paused) return WALL_STATES.paused;
        if (state?.starting || state?.auto) return WALL_STATES.starting;
        return WALL_STATES.idle;
    },
    /** Running, starting or waiting for its camera: the computer resumes a waiting watcher by itself, so it counts as running. */
    monitorActive(device) {
        const state = this.monitoringNow(device);
        return Boolean(state?.armed || state?.starting || state?.auto || state?.background);
    },
    /** The computer has gone quiet for a while: what the tile shows may already be past. */
    reportsLate: (device) => device?.presence === 'delayed',
    /** Something worth a look: an event running or one nobody has acknowledged yet. */
    hasActivity(device) {
        return this.wallState(device).key === 'event' || this.openEvents.some((event) => event.deviceRef === device.id && !event.acknowledged_at);
    },
    get wallDevices() {
        return this.cameras.filter((device) => (!this.wall.site || device.site_id === Number(this.wall.site)) && (!this.wall.active || this.hasActivity(device)));
    },
    camerasAt(site) { return this.cameras.filter((device) => device.site_id === site.id).length; },
    get wallSummary() {
        return {
            online: this.cameras.filter((device) => device.presence !== 'offline').length,
            total: this.cameras.length,
            watched: this.cameras.filter((device) => ['armed', 'event'].includes(this.wallState(device).key)).length,
            running: this.cameras.filter((device) => this.wallState(device).key === 'event').length,
            phones: this.phones.filter((phone) => phone.presence !== 'offline').length,
        };
    },
    /** "12 min", "2 h", "3 Tagen": how long since, to follow "seit". */
    since(iso) {
        const seconds = Math.max(0, Math.round((this.now + this.skew - Date.parse(iso)) / 1000));
        if (seconds < 60) return `${seconds} s`;
        if (seconds < 3600) return `${Math.floor(seconds / 60)} min`;
        if (seconds < 86400) return `${Math.floor(seconds / 3600)} h`;
        const days = Math.floor(seconds / 86400);
        return days === 1 ? '1 Tag' : `${days} Tagen`;
    },
    batteryLevel(device) {
        const level = device?.info?.battery?.level;
        return level == null ? null : Math.round(level);
    },
    batteryLow(device) { const level = this.batteryLevel(device); return level != null && level <= 20; },
    /** Short notes in place of the old number cards: what is off and what runs low. */
    get wallProblems() {
        const chips = [];
        for (const device of this.cameras) {
            const name = this.deviceName(device);
            if (device.presence === 'offline') {
                chips.push({ key: `device-${device.id}`, icon: 'plug-off', href: `/devices/${device.id}?tab=connection`,
                    text: device.seen_at ? `${name} offline seit ${this.since(device.seen_at)}` : `${name} noch nie verbunden` });
            } else if (this.batteryLow(device)) {
                chips.push({ key: `battery-${device.id}`, icon: 'battery', href: `/devices/${device.id}`, label: 'Akku niedrig:', text: `${name} ${this.batteryLevel(device)} %` });
            }
        }
        for (const agent of this.agents) {
            if (agent.presence === 'offline') chips.push({ key: `agent-${agent.id}`, icon: 'plug-off', href: '/devices', label: 'Rechner', text: `${agent.name} offline seit ${this.since(agent.last_seen_at)}` });
            else if (agent.presence === 'delayed') chips.push({ key: `agent-${agent.id}`, icon: 'clock', href: '/devices', label: 'Rechner', text: `${agent.name} meldet sich verzögert` });
        }
        return chips;
    },
    /** What to try first when a phone has gone quiet, by the way it was connected. */
    offlineHint(device) {
        if (device.connection === 'usb') return 'USB-Kabel und Rechner prüfen';
        if (device.connection === 'wlan') return 'WLAN von Handy und Rechner prüfen';
        if (device.connection === 'direct') return 'Prüfe, ob Andock Mobil auf dem Handy läuft';
        return 'Prüfe, ob Andock am Standort läuft';
    },
    siteSummary(site) {
        const computers = this.agentsOf(site).map((agent) => `${agent.name} ${this.presenceLabel(agent.presence).toLowerCase()}`);
        const count = this.camerasAt(site);
        return [computers.length ? computers.join(', ') : 'Andock Mobil direkt', `${count} ${count === 1 ? 'Kamera' : 'Kameras'}`].join(' · ');
    },
    siteOnline(site) {
        return this.agentsOf(site).some((agent) => agent.presence !== 'offline') || this.cameras.some((device) => device.site_id === site.id && device.presence !== 'offline');
    },

    // previews: one image per phone, kept on the server, sent while somebody looks
    previewUrl(device) {
        return device?.preview_device_id && device.preview_at ? `/web-api/devices/${device.preview_device_id}/preview?v=${encodeURIComponent(device.preview_at)}` : '';
    },
    hasPreview(device) { const url = this.previewUrl(device); return Boolean(url && !this.brokenPreviews[url]); },
    previewStale(device) { return !device?.preview_at || (this.now + this.skew - Date.parse(device.preview_at)) / 1000 > PREVIEW_STALE_SECONDS; },
    previewLabel(device) { return `${this.previewStale(device) ? 'Vorschau veraltet' : 'Vorschau'} · ${this.ago(device.preview_at)}`; },
    previewAlt(device) { return `Vorschau von ${this.deviceName(device)}, ${this.ago(device.preview_at)}`; },
    /** Only the Windows service sends pictures (capability "preview"), and only of the phones it watches itself. */
    previewHint(device) {
        const computer = this.routes(device).find((route) => route.kind === 'computer');
        const state = this.monitoringNow(device);
        if (computer?.capabilities.includes('preview')) {
            if (state?.armed && !state.background) return { title: 'Keine Vorschau von diesem Rechner', text: 'Vorschaubilder kommen, wenn die Überwachung im Hintergrund läuft.' };
            return { title: 'Keine Vorschau', text: state?.armed ? 'Bilder kommen, während die Überwachung läuft' : 'Bilder kommen, sobald die Überwachung läuft' };
        }
        if (!computer) return { title: 'Keine Vorschau', text: 'Vorschaubilder kommen von Andock auf einem Windows-Rechner.' };
        return { title: 'Keine Vorschau von diesem Rechner', text: 'Vorschaubilder kommen, wenn die Überwachung im Hintergrund läuft (Andock ab 0.3.4 unter Windows).' };
    },
    /** "Letztes Bild 14:03", with the date once it is not from today. */
    lastPictureLabel(device) {
        if (!device?.preview_at) return '';
        const today = localDay(this.now) === localDay(device.preview_at);
        return `Letztes Bild ${today ? this.time(device.preview_at) : new Date(device.preview_at).toLocaleString('de-DE', { dateStyle: 'short', timeStyle: 'short' })}`;
    },
    get bigDevice() { return this.cameras.find((device) => device.id === this.wall.big) ?? null; },
    openBig(device) {
        this.wall.big = device.id;
        this.$nextTick(() => this.$refs.bigPreview?.showModal());
    },
    bigFullscreen() {
        const image = this.$refs.bigImage;
        (image?.requestFullscreen ?? image?.webkitRequestFullscreen)?.call(image);
    },
    wallFullscreen() {
        const wall = this.$refs.wall;
        (wall?.requestFullscreen ?? wall?.webkitRequestFullscreen)?.call(wall);
    },
    setGrid(value) {
        this.wall.grid = value;
        try { localStorage.setItem('andock.grid', value); } catch { /* private mode: the choice lasts for this page */ }
    },
    setMobileGrid(value) {
        this.wall.mobileGrid = value;
        try { localStorage.setItem('andock.mobileGrid', value); } catch { /* private mode: the choice lasts for this page */ }
    },
    /** Literal class names, so Tailwind finds them. Below md the wall is a list or, by choice, two columns. */
    get gridClass() {
        const count = this.wallDevices.length;
        const columns = this.wall.grid === 'auto' ? (count <= 1 ? 1 : count <= 4 ? 2 : 3) : Number(this.wall.grid);
        const wide = { 1: 'md:grid-cols-1', 2: 'md:grid-cols-2', 3: 'md:grid-cols-2 lg:grid-cols-3' }[columns];
        return this.wall.mobileGrid === '2' ? `max-md:grid-cols-2 max-md:gap-2 ${wide}` : wide;
    },
    /** Small tiles on a phone keep only the name, the state and the picture. */
    get compactTiles() { return this.wall.mobileGrid === '2'; },
    recordingsOf(device) { return `/recordings?site_id=${device.site_id}&device_id=${encodeURIComponent(this.deviceKey(device))}`; },

    // events of the wall
    eventLevel,
    levelLabel: (event) => EVENT_LEVELS[eventLevel(event)],
    get unseen() { return this.openEvents.filter((event) => !event.acknowledged_at); },
    /** Open events, also those beyond the 200 loaded. */
    get openCount() { return this.unseen.length + Math.max(0, this.openTotal - this.openEvents.length); },
    get railCounts() {
        const counts = { all: this.unseen.length, alarm: 0, detected: 0, motion: 0 };
        for (const event of this.unseen) counts[eventLevel(event)] += 1;
        return counts;
    },
    get railEvents() { return this.unseen.filter((event) => this.wall.level === 'all' || eventLevel(event) === this.wall.level); },
    /** It acknowledges for everybody and on the computers too, so the button says "quittieren" and how many under a filter. */
    get acknowledgeShownLabel() {
        const count = this.railEvents.length;
        if (this.open === 'ackAll') return `Wirklich ${count} quittieren`;
        return this.wall.level === 'all' ? 'Alle quittieren' : `Alle ${count} quittieren`;
    },
    /** Acknowledges what the rail shows, a few at a time. */
    async acknowledgeShown() {
        if (this.wall.acknowledging) return;
        this.open = null;
        this.wall.acknowledging = true;
        try {
            const shown = this.railEvents.slice();
            for (let index = 0; index < shown.length; index += 6) await Promise.all(shown.slice(index, index + 6).map((event) => this.acknowledgeEvent(event)));
        } finally {
            this.wall.acknowledging = false;
        }
    },
    lastEvent(device) {
        return [...this.openEvents, ...this.todayEvents].filter((event) => event.deviceRef === device.id).sort((a, b) => Date.parse(b.started_at) - Date.parse(a.started_at))[0] ?? null;
    },
    dayCounts(device) {
        const counts = { alarm: 0, detected: 0, motion: 0 };
        for (const event of this.eventsOf(device, this.todayEvents)) counts[eventLevel(event)] += 1;
        return counts;
    },
    dayCountsLabel(device) {
        const counts = this.dayCounts(device);
        // Label first, as the rail does: "Erkannt 3" reads right, "3 Erkannt" does not.
        const parts = Object.entries(EVENT_LEVELS).filter(([level]) => counts[level]).map(([level, label]) => `${label} ${counts[level]}`);
        return parts.length ? `Heute ${parts.join(' · ')}` : 'Heute noch kein Ereignis';
    },
    get openAlarms() { return this.unseen.filter((event) => eventLevel(event) === 'alarm').length; },

    // today's timeline, one lane per device
    get dayStart() {
        const midnight = new Date(this.now);
        midnight.setHours(0, 0, 0, 0);
        return midnight.getTime();
    },
    get dayNow() { return Math.min(100, ((this.now - this.dayStart) / DAY) * 100); },
    dayLanes(devices) {
        return devices.map((device) => ({
            device,
            marks: this.eventsOf(device, this.todayEvents).filter((event) => Date.parse(event.started_at) >= this.dayStart).map((event) => ({
                event, level: eventLevel(event), left: Math.min(100, Math.max(0, ((Date.parse(event.started_at) - this.dayStart) / DAY) * 100)),
            })),
        }));
    },
    markUrl(event) { return event.recording ? this.recordingUrl(event) : `/events?day=${localDay(event.started_at)}`; },
    markLabel(event) { return [this.levelLabel(event), this.eventKinds(event), event.area, this.time(event.started_at), event.recording ? 'Aufnahme ansehen' : 'Ereignisse des Tages'].filter(Boolean).join(' · '); },

    // the page "Überwachung"
    rulesSummary(device) {
        const rules = device.monitoring;
        if (!rules?.areas?.length) return 'Noch keine Regeln am Standort gespeichert';
        const active = rules.areas.filter((area) => area.enabled !== false);
        const kinds = [...new Set(active.flatMap((area) => area.kinds ?? []))].map((kind) => KINDS[kind] ?? kind);
        return [
            active.length === rules.areas.length ? `${active.length} ${active.length === 1 ? 'Bereich' : 'Bereiche'}` : `${active.length} von ${rules.areas.length} Bereichen aktiv`,
            kinds.join(', ') || 'kein Auslöser',
            `Vorlauf ${rules.lead ?? 3} s`,
            `Nachlauf ${rules.tail ?? 5} s`,
        ].join(' · ');
    },
    /** What stands in the way, in one sentence: the site's own problem, the connection, or why the switch is off. */
    monitoringProblem(device) {
        if (device.presence === 'offline') return device.seen_at ? `Seit ${this.since(device.seen_at)} keine Verbindung. ${this.offlineHint(device)}.` : 'Noch nie verbunden.';
        const problem = this.monitoringNow(device)?.problem;
        if (problem) return problem;
        if (this.reportsLate(device)) return `Meldet sich verzögert, zuletzt ${this.ago(device.seen_at)}. Der Stand kann veraltet sein.`;
        return this.blocked(device, this.monitorActive(device) ? 'monitoring_stop' : 'monitoring_start');
    },
    get startable() { return this.cameras.filter((device) => !this.monitorActive(device) && !this.blocked(device, 'monitoring_start')); },
    get stoppable() { return this.cameras.filter((device) => this.monitorActive(device) && !this.blocked(device, 'monitoring_stop')); },
    /** Sends one command to each device, then asks for the new state once. */
    async sendAll(devices, type) {
        if (this.busy || !devices.length) return;
        this.busy = true;
        this.open = null;
        this.notice = '';
        const failed = [];
        try {
            for (const device of devices) {
                try {
                    await request('POST', '/web-api/commands', { ...this.address(device, type), type });
                } catch (error) {
                    failed.push(`${this.deviceName(device)}: ${error.message}`);
                }
            }
            if (failed.length) this.error = failed.join(' ');
            else this.notice = `Gesendet an ${devices.length} ${devices.length === 1 ? 'Gerät' : 'Geräte'}. Der Stand erscheint, sobald der Standort den Befehl abholt.`;
            await this.refresh();
        } finally {
            this.busy = false;
        }
    },

    // ---- vision and notifications (settings page) ----
    visionBlocked(agent) {
        if (!agent.vision) return 'Dieser Rechner hat seine Erkennungseinstellungen noch nicht gemeldet.';
        if (agent.presence === 'offline') return 'Der Rechner am Standort ist nicht erreichbar.';
        if (!(agent.capabilities ?? []).includes('vision_config')) return 'Diese Andock-Version am Standort lässt sich nicht aus dem Web einstellen.';
        return '';
    },
    visionSummary(agent) {
        if (!agent.vision) return 'Noch nicht gemeldet';
        const active = VISION_SWITCHES.slice(0, 3).filter((item) => agent.vision[item.key]).map((item) => item.label.split(' ')[0]);
        return active.length ? `Erkennt ${active.join(', ')}` : 'Alle Erkennungsarten aus';
    },
    startVision(agent) {
        const values = {};
        for (const { key } of [...VISION_SWITCHES, ...VISION_FIELDS]) values[key] = agent.vision[key];
        values.objectModel = agent.vision.objectModel;
        this.visionEdit = { agentId: agent.id, values };
    },
    async saveVision(agent) {
        if (this.busy) return;
        this.busy = true;
        try {
            const settings = { ...this.visionEdit.values };
            for (const { key } of VISION_FIELDS) settings[key] = Number(settings[key]);
            await request('POST', '/web-api/commands', { agent_id: agent.id, type: 'vision_config', payload: { settings } });
            this.visionEdit = { agentId: null, values: {} };
            this.notice = `Gesendet. ${agent.name} übernimmt die Einstellungen, sobald er den Befehl abholt.`;
            await this.refresh();
        } catch (error) {
            this.error = error.message;
        } finally {
            this.busy = false;
        }
    },
    async setNotify(enabled) {
        try {
            const { account } = await request('PATCH', '/web-api/account', { notify_events: enabled });
            this.account = account;
        } catch (error) {
            this.error = error.message;
        }
    },

    // ---- presence ----
    presenceLabel: (presence) => PRESENCE[presence] ?? PRESENCE.offline,
    presenceBadge: (presence) => `badge-${PRESENCE[presence] ? presence : 'offline'}`,
    agentOf(device) { return [...this.agents, ...this.phones].find((agent) => agent.id === device.agent_id); },
    agentsOf(site) { return this.agents.filter((agent) => agent.site_id === site.id); },
    devicesOf(agent) { return this.devices.filter((device) => this.onRoute(device, agent.id)); },

    // ---- routes: one phone can reach the server through a computer and by itself ----
    routes: (device) => device?.routes ?? [],
    onRoute(device, agentId) { return this.routes(device).some((route) => route.agent_id === agentId); },
    /** The device a recording, event or command belongs to, named by the agent and the id that agent uses. */
    deviceFor(agentId, key) {
        return this.devices.find((device) => this.routes(device).some((route) => route.agent_id === agentId && (route.serial === key || device.device_id === key)));
    },
    /** Devices that only report by themselves; no computer lists them. */
    get directDevices() { return this.devices.filter((device) => !this.routes(device).some((route) => route.kind === 'computer')); },
    directRoute(device) { return this.routes(device).find((route) => route.kind === 'phone') ?? null; },
    activeRoute(device) { return this.routes(device).find((route) => route.active) ?? null; },
    /** The best route that is present and can run this action. */
    routeFor(device, type) {
        return this.routes(device).find((route) => route.presence !== 'offline' && route.capabilities.includes(type)) ?? null;
    },
    /** Where a command for this device goes. The server checks it again. */
    address(device, type) {
        const route = this.routeFor(device, type) ?? this.routes(device).find((item) => item.capabilities.includes(type));
        return route
            ? { agent_id: route.agent_id, device_id: route.kind === 'phone' ? device.device_id : route.serial || device.device_id }
            : { agent_id: device.agent_id, device_id: device.serial || device.device_id };
    },
    routeLabel(route) {
        if (route.kind === 'phone') return `Direkt${NETWORKS[route.network] ? ` · ${NETWORKS[route.network]}` : ''}`;
        return `Über ${route.agent ?? 'Rechner'} · ${CONNECTIONS[route.connection] ?? route.connection ?? '–'}`;
    },
    routeState(route) {
        if (route.presence === 'offline') return { label: 'Nicht verbunden', badge: 'badge-offline' };
        if (route.active) return { label: route.presence === 'delayed' ? 'Aktiv · verzögert' : 'Aktiv', badge: route.presence === 'delayed' ? 'badge-delayed' : 'badge-online' };
        return { label: 'In Bereitschaft', badge: 'badge-offline' };
    },
    megabytesUsed(usage) {
        if (!usage) return '';
        return `${this.megabytes((usage.sent_bytes ?? 0) + (usage.received_bytes ?? 0))} seit ${new Date(usage.since ?? Date.now()).toLocaleDateString('de-DE')}`;
    },
    get onlineAgents() { return this.agents.filter((agent) => agent.presence === 'online').length; },
    get onlineDevices() { return this.devices.filter((device) => device.presence !== 'offline').length; },
    get problems() {
        return this.agents.filter((agent) => agent.presence !== 'online' || agent.last_error).map((agent) => ({
            id: agent.id,
            title: `${agent.name} · ${agent.site?.name ?? ''}`,
            text: agent.last_error || (agent.presence === 'delayed' ? `Meldet sich verzögert, zuletzt ${this.ago(agent.last_seen_at)}.` : `Nicht erreichbar, zuletzt gesehen ${this.ago(agent.last_seen_at)}.`),
            presence: agent.presence,
        }));
    },

    /** Same thresholds as the server (StatusController). */
    presenceOf(iso) {
        if (!iso) return 'offline';
        const age = (this.now + this.skew - Date.parse(iso)) / 1000;
        return age <= 45 ? 'online' : age <= 300 ? 'delayed' : 'offline';
    },

    // ---- direct pairing: the phone's own app reports to the server ----
    /** Makes a one-time code, for a device a computer already reports or for a new one at a site. */
    async startPairing(target) {
        if (this.pairing.busy) return;
        const body = target?.id ? { device: target.id } : { site_id: Number(this.pairing.site || this.sites[0]?.id) };
        this.pairing = { ...this.pairing, open: true, busy: true, error: '', code: '', link: '', qr: '', target: target ?? null };
        try {
            const made = await request('POST', '/web-api/pairing-codes', body);
            this.pairing = { ...this.pairing, busy: false, code: made.code, link: made.link, server: made.server,
                expiresAt: Date.now() + made.seconds * 1000, known: this.phones.map((phone) => phone.id), qr: this.qrSvg(made.link) };
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.refresh(), 3000);
        } catch (error) {
            this.pairing = { ...this.pairing, busy: false, error: error.message };
        }
    },
    /** A QR code as SVG markup. */
    qrSvg(text) {
        const qr = qrcode(0, 'M');
        qr.addData(text);
        qr.make();
        return qr.createSvgTag({ cellSize: 6, margin: 3, scalable: true });
    },
    /** Phones that signed in with the app since this page was opened. */
    get arrivedPhones() { return this.knownPhones ? this.phones.filter((phone) => !this.knownPhones.includes(phone.id)) : []; },
    closePairing() { this.pairing = { ...this.pairing, open: false, code: '', link: '', qr: '', error: '' }; },
    get pairingLeft() {
        const seconds = Math.max(0, Math.round((this.pairing.expiresAt - this.now) / 1000));
        return seconds ? `noch ${Math.max(1, Math.round(seconds / 60))} min gültig` : 'abgelaufen';
    },
    /** True once a phone has handed in the code shown. */
    get pairingDone() {
        if (!this.pairing.code) return false;
        if (this.pairing.target) return Boolean(this.directRoute(this.device ?? this.pairing.target));
        return this.phones.some((phone) => !(this.pairing.known ?? []).includes(phone.id));
    },
    async revokeDirect(route) {
        if (this.busy) return;
        this.busy = true;
        try {
            await request('DELETE', `/web-api/agents/${route.agent_id}`);
            this.notice = 'Der direkte Zugang wurde widerrufen. Das Handy meldet sich erst wieder, wenn du es neu koppelst.';
            this.open = null;
            this.closePairing();
            await this.refresh();
        } catch (error) {
            this.error = error.message;
        } finally {
            this.busy = false;
        }
    },

    // ---- formatting ----
    ago(iso) {
        if (!iso) return 'noch nie';
        const seconds = Math.max(0, Math.round((this.now + this.skew - Date.parse(iso)) / 1000));
        if (seconds < 60) return `vor ${seconds} s`;
        if (seconds < 3600) return `vor ${Math.floor(seconds / 60)} min`;
        if (seconds < 86400) return `vor ${Math.floor(seconds / 3600)} h`;
        return `am ${new Date(iso).toLocaleDateString('de-DE')}`;
    },
    dateTime: (iso) => (iso ? new Date(iso).toLocaleString('de-DE', { dateStyle: 'short', timeStyle: 'medium' }) : '–'),
    connection(device) {
        const label = CONNECTIONS[device.connection] ?? device.connection ?? '–';
        const network = device.connection === 'direct' ? NETWORKS[this.directRoute(device)?.network] : null;
        return network ? `${label} · ${network}` : label;
    },
    megabytes: (bytes) => `${((bytes || 0) / 1048576).toLocaleString('de-DE', { maximumFractionDigits: 1 })} MB`,
    isImage: (recording) => (recording.mime_type || '').startsWith('image/') || /\.png$/i.test(recording.name || ''),
    viewUrl: (id) => `/recordings/${id}/download?inline=1`,
    downloadUrl: (id) => `/recordings/${id}/download`,

    // ---- commands ----
    commandLabel: (command) => COMMAND_LABELS[command.type] ?? command.type,
    commandState(command) {
        const expired = command.status === 'queued' && command.expires_at && Date.parse(command.expires_at) < this.now + this.skew;
        return COMMAND_STATES[expired ? 'expired' : command.status] ?? COMMAND_STATES.queued;
    },
    commandDevice(command) {
        const device = this.deviceFor(command.agent_id, command.device_id);
        return device ? device.name || device.model || device.device_id : command.device_id || '–';
    },
    commandResult(command) {
        if (command.error) return command.error;
        return command.result ? JSON.stringify(command.result, null, 2) : '';
    },
    lastCommand(device) {
        return this.commands.find((command) => this.routes(device).some((route) => route.agent_id === command.agent_id && (command.device_id === route.serial || command.device_id === device.device_id)));
    },
    /** Empty when the action can run, otherwise the reason shown to the user. */
    blocked(device, type) {
        if (this.routeFor(device, type)) return '';
        const routes = this.routes(device);
        const able = routes.filter((route) => route.capabilities.includes(type));
        if (!able.length) return routes.every((route) => route.kind === 'phone') ? 'Das geht nur mit einem Rechner am Standort, an dem das Handy hängt.' : 'Diese Andock-Version am Standort unterstützt die Aktion nicht.';
        // The computer ends a watcher that waits for its phone without the phone.
        if (type === 'monitoring_stop' && able.some((route) => route.kind === 'computer' && this.presenceOf(route.agent_seen_at) !== 'offline')) return '';
        // Something else still carries the phone, but not this action.
        if (device.presence !== 'offline') return COMPUTER_ONLY;
        if (able.some((route) => route.kind === 'computer' && this.presenceOf(route.agent_seen_at) !== 'offline')) return 'Das Gerät ist nicht verbunden.';
        return able.some((route) => route.kind === 'computer') ? 'Der Rechner am Standort ist nicht erreichbar.' : 'Das Handy meldet sich nicht.';
    },
    async send(device, type) {
        const key = `${device.id}:${type}`;
        if (this.sending[key]) return;
        this.sending[key] = true;
        this.notice = '';
        try {
            await request('POST', '/web-api/commands', { ...this.address(device, type), type });
            await this.refresh();
        } catch (error) {
            this.error = error.message;
        } finally {
            this.sending[key] = false;
        }
    },

    // ---- live picture ----
    // The picture travels directly between this browser and the computer at the site (WebRTC).
    // The server only passes on one offer and one answer.
    liveLabel() {
        const { state, path } = this.live;
        if (state === 'connected') return path === 'relay' ? 'Über Relay verbunden' : 'Direkt verbunden';
        if (state === 'waiting' && this.live.direct) return 'Wartet auf das Handy';
        return LIVE_STATES[state] ?? '';
    },
    get liveActive() { return !['idle', 'failed'].includes(this.live.state); },
    liveSource: (direct) => (direct ? 'Das Handy' : 'Der Rechner am Standort'),
    liveUnreachable() {
        const other = this.live.direct ? 'dem Handy' : 'dem Rechner am Standort';
        return this.liveConfig.relay
            ? `Zwischen diesem Browser und ${other} kam keine Verbindung zustande, auch nicht über das Relay.`
            : `Zwischen diesem Browser und ${other} kam keine direkte Verbindung zustande.`;
    },
    liveBlocked() {
        if (!this.device) return '';
        if (!window.RTCPeerConnection) return 'Dieser Browser kann kein Livebild anzeigen.';
        const blocked = this.blocked(this.device, 'live_start');
        if (blocked) return blocked;
        return this.device.connection === 'host' ? 'Das Livebild gibt es bisher nur für Handys.' : '';
    },
    async startLive() {
        if (this.liveActive || this.liveBlocked()) return;
        const run = this.live.run + 1;
        this.live = { state: 'preparing', error: '', path: '', run, direct: false };
        const current = () => this.live.run === run && this.live.state !== 'idle';
        const device = this.address(this.device, 'live_start');
        const direct = this.routeFor(this.device, 'live_start')?.kind === 'phone';
        this.live.direct = direct;
        // The relay access is made for this one picture and ends by itself.
        const ice = await request('GET', '/web-api/live/ice').catch(() => ({ ice_servers: this.liveConfig.ice_servers ?? [] }));
        if (!current()) return;
        const peer = new RTCPeerConnection({ iceServers: ice.ice_servers ?? [] });
        this.livePeer = peer;
        this.liveDevice = device;
        try {
            peer.addTransceiver('video', { direction: 'recvonly' });
            // Zoom, lens and light travel on the same connection; the computer at the site checks every message.
            const channel = peer.createDataChannel('andock-control');
            this.liveChannel = channel;
            channel.addEventListener('message', (event) => current() && peer === this.livePeer && this.onLiveControl(event.data));
            peer.addEventListener('track', (event) => {
                const video = this.$refs.liveVideo;
                if (video && current()) video.srcObject = event.streams[0] ?? new MediaStream([event.track]);
            });
            peer.addEventListener('connectionstatechange', async () => {
                if (!current()) return;
                if (peer.connectionState === 'connected') {
                    this.live.state = 'connected';
                    this.live.path = await livePath(peer);
                } else if (peer.connectionState === 'disconnected') {
                    this.live.state = 'interrupted';
                } else if (['failed', 'closed'].includes(peer.connectionState)) {
                    this.endLive(this.live.state === 'connecting'
                        ? this.liveUnreachable()
                        : 'Die Verbindung wurde beendet.');
                }
            });
            await peer.setLocalDescription(await peer.createOffer());
            // The offer carries every candidate: the command channel takes one message each way.
            await Promise.race([sleep(4000), new Promise((resolve) => {
                const check = () => peer.iceGatheringState === 'complete' && resolve();
                peer.addEventListener('icegatheringstatechange', check);
                check();
            })]);
            if (!current()) return;
            this.live.state = 'waiting';
            const { command } = await request('POST', '/web-api/commands', { ...device, type: 'live_start', payload: { sdp: peer.localDescription.sdp } });
            const deadline = Date.now() + (this.liveConfig.answer_seconds + 5) * 1000;
            let answer = null;
            while (current() && !answer) {
                await sleep(1000);
                const { command: now } = await request('GET', `/web-api/commands/${command.id}`);
                if (now.status === 'failed') throw new Error(now.error || `${this.liveSource(direct)} konnte die Kamera nicht starten.`);
                if (now.status === 'succeeded') answer = now.result?.sdp;
                else if (Date.now() > deadline) throw new Error(`${this.liveSource(direct)} hat nicht rechtzeitig geantwortet.`);
            }
            if (!current()) return;
            if (!answer) throw new Error(`${this.liveSource(direct)} hat keine Antwort geschickt.`);
            this.live.state = 'connecting';
            // Text fields lose their final line break on the way; a session description needs it.
            await peer.setRemoteDescription({ type: 'answer', sdp: `${answer.trim()}\r\n` });
            // Without a usable address on this side the browser never reports a failure by itself.
            await sleep(30000);
            if (current() && peer === this.livePeer && this.live.state === 'connecting') this.endLive(this.liveUnreachable());
        } catch (error) {
            if (current()) this.endLive(error.message);
        }
    },
    /** Closes the connection here; the computer at the site notices and stops the camera. */
    endLive(error = '') {
        this.livePeer?.close();
        this.livePeer = null;
        this.liveChannel = null;
        this.liveControl = null;
        this.liveNote = '';
        clearTimeout(this.liveZoomTimer);
        this.liveZoomTimer = null;
        if (this.$refs.liveVideo) this.$refs.liveVideo.srcObject = null;
        this.live = { state: error ? 'failed' : 'idle', error, path: '', run: this.live.run, direct: this.live.direct };
    },
    async stopLive() {
        const device = this.liveDevice;
        this.endLive();
        // Not needed for the picture to end, but it frees the camera at once.
        if (device) await request('POST', '/web-api/commands', { ...device, type: 'live_stop' }).catch(() => {});
    },
    /** The computer at the site says what the camera is set to, or why a wish was not fulfilled. */
    onLiveControl(data) {
        let message = null;
        try { message = JSON.parse(data); } catch { return; }
        if (message?.type === 'error') {
            this.liveNote = String(message.message ?? '');
            clearTimeout(this.liveNoteTimer);
            this.liveNoteTimer = setTimeout(() => { this.liveNote = ''; }, 6000);
        } else if (message?.type === 'state') {
            // While the slider moves, its own value counts: the phone zooms in steps and answers a little later.
            const moving = Date.now() - (this.liveZoomAt ?? 0) < 700;
            const zoom = moving && this.liveControl ? this.liveControl.zoom : Number(message.zoom) || 1;
            this.liveControl = { ...message, cameras: Array.isArray(message.cameras) ? message.cameras : [], zoom };
        }
    },
    liveWish(wish) {
        if (this.liveChannel?.readyState === 'open') this.liveChannel.send(JSON.stringify(wish));
    },
    /** Sent at most ten times a second: a slider moves faster than the phone zooms. */
    liveZoom(value) {
        const control = this.liveControl;
        if (!control || control.read_only) return;
        control.zoom = Math.min(control.zoom_max, Math.max(control.zoom_min, Number(value) || 1));
        this.liveZoomAt = Date.now();
        this.liveZoomTimer ??= setTimeout(() => {
            this.liveZoomTimer = null;
            if (this.liveControl) this.liveWish({ zoom: Math.round(this.liveControl.zoom * 100) / 100 });
        }, 100);
    },
    liveZoomLabel() {
        const zoom = this.liveControl?.zoom ?? 1;
        return `${zoom.toLocaleString('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}×`;
    },
    liveFullscreen() {
        const video = this.$refs.liveVideo;
        (video?.requestFullscreen ?? video?.webkitEnterFullscreen)?.call(video);
    },

    /** Asks for everything the data tab shows; sensors only where the computer supports them. */
    async refreshData(device) {
        await this.send(device, 'device_info');
        if (this.routeFor(device, 'sensor_snapshot')) await this.send(device, 'sensor_snapshot');
    },

    // ---- device page ----
    number,
    battery(device) { return device?.info?.battery ?? {}; },
    usage(used, total) { return total ? Math.min(100, Math.round((used / total) * 100)) : 0; },
    memoryUsed(info) { return info?.memory?.total_mb ? info.memory.total_mb - (info.memory.available_mb ?? 0) : 0; },
    cpuTemperature(info) {
        const hit = Object.entries(info?.temperatures ?? {}).find(([name]) => /cpu|ap|soc/i.test(name));
        return hit ? `${number(hit[1], 1)} °C` : '–';
    },
    sensorTiles() { return sensorTiles(this.device?.sensors); },
    cameraTitle: (camera) => [FACINGS[camera.facing] ?? camera.facing, ROLES[camera.role]].filter(Boolean).join(' · '),
    cameraFacts(camera) {
        return [
            camera.max_size ? camera.max_size.replace('x', ' × ') : null,
            camera.zoom_max > camera.zoom_min ? `Zoom ${number(camera.zoom_min, 1)}–${number(camera.zoom_max, 1)}×` : null,
            camera.fov ? `Bildwinkel ${number(camera.fov)}°` : null,
        ].filter(Boolean).join(' · ');
    },

    // ---- settings ----
    startEdit(kind, item) {
        this.edit = { kind, id: item.id, name: item.name, site: item.site?.name ?? '' };
    },
    cancelEdit() {
        this.edit = { kind: null, id: null, name: '', site: '' };
    },
    editing(kind, item) { return this.edit.kind === kind && this.edit.id === item.id; },
    async saveEdit() {
        const { kind, id, name, site } = this.edit;
        if (!name.trim() || (kind === 'agent' && !site.trim())) {
            this.error = 'Gib einen Namen ein.';
            return;
        }
        try {
            if (kind === 'site') await request('PATCH', `/web-api/sites/${id}`, { name });
            else await request('PATCH', `/web-api/agents/${id}`, { name, site_name: site });
            this.cancelEdit();
            this.notice = 'Gespeichert';
            await this.refresh();
        } catch (error) {
            this.error = error.message;
        }
    },
}));

Alpine.start();
