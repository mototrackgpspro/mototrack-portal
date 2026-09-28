/**
 * GPS data sources for the login scene.
 *
 * Every provider has the same tiny interface:
 *     start(onUpdate: (records: GPSRecord[]) => void)
 *     stop()
 *
 * GPSRecord (normalised):
 *     { id, type, speed (km/h), status ('moving'|'online'|'idle'|'offline'), lat, lng, heading, updatedAt }
 *
 * Swap MockGPSProvider for PollingGPSProvider (Laravel API) or SocketGPSProvider
 * (Socket.IO / Redis / Traccar) without touching any animation code.
 */

export const GPS_STATUSES = ['moving', 'online', 'idle', 'offline'];

/** Turns any backend shape into a GPSRecord. Override `map` in provider options for custom APIs. */
export function normalizeRecord(raw, fallback = {}) {
    const speed = Number(raw.speed ?? raw.spd ?? fallback.speed ?? 0);
    let status = String(raw.status ?? raw.online ?? fallback.status ?? '').toLowerCase();
    // map common GPSWox / Traccar values onto the four display states
    if (status === 'engine' || status === 'ack') status = speed > 3 ? 'moving' : 'idle';
    if (!GPS_STATUSES.includes(status)) status = speed > 3 ? 'moving' : 'online';
    return {
        id: String(raw.id ?? raw.name ?? fallback.id),
        type: raw.type ?? fallback.type ?? 'car',
        speed: Math.max(0, Math.round(speed)),
        status,
        lat: Number(raw.lat ?? raw.latitude ?? fallback.lat ?? 0),
        lng: Number(raw.lng ?? raw.longitude ?? fallback.lng ?? 0),
        heading: Number(raw.heading ?? raw.course ?? 0),
        updatedAt: raw.timestamp ? new Date(Number(raw.timestamp) * 1000) : new Date(),
    };
}

/* ---------------------------------------------------------------------- */
/** Simulated live data: speeds drift realistically, coordinates advance along the bridge. */
export class MockGPSProvider {
    constructor(vehicles, { intervalMs = 1000 } = {}) {
        this.vehicles = vehicles.map(v => ({ ...v, base: v.speed }));
        this.intervalMs = intervalMs;
        this.timer = null;
    }

    start(onUpdate) {
        const tick = () => {
            const now = Date.now() / 1000;
            const records = this.vehicles.map((v, i) => {
                // smooth speed variation ±15% around the base speed
                const drift = Math.sin(now * .11 + i * 1.7) * .1 + Math.sin(now * .037 + i) * .05;
                v.speed = Math.max(0, v.base * (1 + drift));
                // ~ metres travelled -> degrees (Padma Bridge runs roughly W→E)
                v.lng += (v.speed / 3.6) * (this.intervalMs / 1000) / 111320 * (v.direction ?? 1);
                return normalizeRecord({ ...v, status: v.status ?? 'moving' });
            });
            onUpdate(records);
        };
        tick();
        this.timer = setInterval(tick, this.intervalMs);
    }

    stop() {
        clearInterval(this.timer);
        this.timer = null;
    }
}

/* ---------------------------------------------------------------------- */
/**
 * Polls a Laravel endpoint, e.g. GET /api/login-showcase-vehicles returning
 *   [{ "id":"BUS-102", "type":"bus", "speed":42, "status":"moving", "lat":23.81, "lng":90.41 }, …]
 * or GPSWox `get_devices_latest` style `{ items: [...] }`.
 */
export class PollingGPSProvider {
    constructor({ url, intervalMs = 5000, headers = {}, map = normalizeRecord } = {}) {
        this.url = url;
        this.intervalMs = intervalMs;
        this.headers = headers;
        this.map = map;
        this.timer = null;
        this.abort = null;
    }

    start(onUpdate) {
        const poll = async () => {
            try {
                this.abort = new AbortController();
                const res = await fetch(this.url, {
                    headers: { Accept: 'application/json', ...this.headers },
                    credentials: 'same-origin',
                    signal: this.abort.signal,
                });
                if (!res.ok) return;
                const json = await res.json();
                const list = Array.isArray(json) ? json : (json.items || json.data || []);
                onUpdate(list.map(r => this.map(r)));
            } catch (e) {
                if (e.name !== 'AbortError') console.warn('[gps-login] polling failed', e);
            }
        };
        poll();
        this.timer = setInterval(poll, this.intervalMs);
    }

    stop() {
        clearInterval(this.timer);
        this.abort?.abort();
    }
}

/* ---------------------------------------------------------------------- */
/**
 * Socket.IO (v2 server in this project: socket/socket.js, Redis-backed).
 * Requires the socket.io client to be loaded on the page (window.io).
 * Listens to `event` (default "position", payload = one record or an array).
 */
export class SocketGPSProvider {
    constructor({ url, path = '/socket.io', room = null, event = 'position', map = normalizeRecord } = {}) {
        Object.assign(this, { url, path, room, event, map });
        this.socket = null;
    }

    start(onUpdate) {
        if (typeof window.io !== 'function') {
            console.warn('[gps-login] socket.io client not loaded — SocketGPSProvider disabled');
            return;
        }
        this.socket = window.io(this.url, { path: this.path, transports: ['websocket'] });
        this.socket.on('connect', () => { if (this.room) this.socket.emit('join', this.room); });
        this.socket.on(this.event, data => {
            const list = Array.isArray(data) ? data : [data];
            onUpdate(list.map(r => this.map(r)));
        });
    }

    stop() {
        this.socket?.close();
        this.socket = null;
    }
}

/** Builds the provider described by window.GPS_LOGIN.tracking */
export function createProvider(config = {}, vehicles = []) {
    switch (config.provider) {
        case 'polling': return new PollingGPSProvider(config);
        case 'socket':  return new SocketGPSProvider(config);
        default:        return new MockGPSProvider(vehicles, config);
    }
}
