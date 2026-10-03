import { normalizeRecord } from './GPSDataProviders.js';

/**
 * Holds the latest tracking state of every vehicle and hides where it comes from.
 *
 *   const tracker = new VehicleTracker(initialVehicles, provider);
 *   tracker.start();
 *   tracker.get('BUS-102')  -> { id, type, speed, status, lat, lng, … }
 *   tracker.onChange(fn)     -> called with (record) whenever a vehicle updates
 *
 * Animation code only ever calls tracker.get(id).
 */
export class VehicleTracker {
    constructor(initialVehicles = [], provider = null) {
        this.state = new Map();
        this.listeners = new Set();
        this.provider = provider;
        this.running = false;
        for (const v of initialVehicles) this.state.set(String(v.id), normalizeRecord(v));
    }

    start() {
        if (this.running || !this.provider) return;
        this.running = true;
        this.provider.start(records => this.ingest(records));
    }

    stop() {
        if (!this.running) return;
        this.running = false;
        this.provider?.stop();
    }

    /** Accepts normalised records from any provider. Unknown ids are ignored. */
    ingest(records) {
        for (const r of records) {
            if (!this.state.has(r.id)) continue;
            const merged = { ...this.state.get(r.id), ...r };
            this.state.set(r.id, merged);
            this.listeners.forEach(fn => fn(merged));
        }
    }

    get(id) {
        return this.state.get(String(id));
    }

    all() {
        return [...this.state.values()];
    }

    onChange(fn) {
        this.listeners.add(fn);
        return () => this.listeners.delete(fn);
    }

    dispose() {
        this.stop();
        this.listeners.clear();
        this.state.clear();
    }
}
