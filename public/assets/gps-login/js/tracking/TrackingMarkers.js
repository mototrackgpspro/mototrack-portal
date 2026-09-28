import * as THREE from 'three';

const STATUS_LABEL = { moving: 'Moving', online: 'Online', idle: 'Idle', offline: 'Offline' };

/**
 * Floating GPS markers ("● BUS-102 / 42 km/h · Moving") drawn as lightweight DOM
 * elements and projected onto the 3D vehicles every frame.
 * Crisp text at any resolution, no extra WebGL draw calls.
 */
export class TrackingMarkers {
    constructor(container, { fadeStart = 330, fadeEnd = 470 } = {}) {
        this.layer = document.createElement('div');
        this.layer.className = 'gps-markers';
        this.layer.setAttribute('aria-hidden', 'true');
        container.appendChild(this.layer);
        this.items = new Map();
        this.v = new THREE.Vector3();
        this.fadeStart = fadeStart;
        this.fadeEnd = fadeEnd;
        this.lastText = new Map();
    }

    #create(id) {
        const el = document.createElement('div');
        el.className = 'gps-marker';
        el.innerHTML = `
            <div class="gps-marker__card">
                <div class="gps-marker__id"><span class="gps-marker__dot"></span><span class="gps-marker__name"></span></div>
                <div class="gps-marker__meta"><span class="gps-marker__speed"></span><span>·</span><span class="gps-marker__status"></span></div>
            </div>
            <div class="gps-marker__stem"></div>
            <div class="gps-marker__pin"></div>`;
        this.layer.appendChild(el);
        const item = {
            el,
            name: el.querySelector('.gps-marker__name'),
            speed: el.querySelector('.gps-marker__speed'),
            status: el.querySelector('.gps-marker__status'),
        };
        item.name.textContent = id;
        this.items.set(id, item);
        return item;
    }

    /**
     * @param {THREE.Camera} camera
     * @param {Vehicle[]} vehicles
     * @param {VehicleTracker} tracker
     * @param {number} width  canvas CSS width
     * @param {number} height canvas CSS height
     */
    update(camera, vehicles, tracker, width, height) {
        for (const vehicle of vehicles) {
            const item = this.items.get(vehicle.id) || this.#create(vehicle.id);
            const state = tracker.get(vehicle.id) || {};

            // text only changes when the data does (avoids layout work every frame)
            const text = `${state.speed ?? 0}|${state.status}`;
            if (this.lastText.get(vehicle.id) !== text) {
                this.lastText.set(vehicle.id, text);
                item.speed.textContent = `${state.speed ?? 0} km/h`;
                item.status.textContent = STATUS_LABEL[state.status] || 'Online';
                item.el.dataset.status = state.status || 'online';
            }

            const dist = camera.position.distanceTo(vehicle.labelAnchor);
            this.v.copy(vehicle.labelAnchor).project(camera);
            const visible = this.v.z < 1 && Math.abs(this.v.x) < 1.15 && Math.abs(this.v.y) < 1.15 && dist < this.fadeEnd;

            if (!visible) {
                item.el.style.opacity = '0';
                continue;
            }
            const x = (this.v.x * .5 + .5) * width;
            const y = (-this.v.y * .5 + .5) * height;
            const fade = 1 - Math.min(Math.max((dist - this.fadeStart) / (this.fadeEnd - this.fadeStart), 0), 1);
            const scale = Math.min(Math.max(260 / dist, .72), 1.05);
            item.el.style.opacity = fade.toFixed(2);
            // anchor = bottom-centre of the marker (the pin) sits on the vehicle
            item.el.style.transform = `translate3d(${x.toFixed(1)}px, ${y.toFixed(1)}px, 0) translate(-50%, -100%) scale(${scale.toFixed(3)})`;
            item.el.style.transformOrigin = '50% 100%';
        }
    }

    dispose() {
        this.layer.remove();
        this.items.clear();
    }
}
