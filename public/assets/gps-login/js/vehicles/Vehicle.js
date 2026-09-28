import * as THREE from 'three';

/**
 * A vehicle driving along one lane of the bridge.
 *
 * The vehicle knows nothing about GPS: every frame it reads its tracking state
 * (speed km/h + status) from VehicleTracker, eases toward that speed, and moves.
 * Positions wrap around far outside the visible, fogged part of the bridge,
 * so the loop is never seen.
 */
export class Vehicle {
    /**
     * @param {object} opts
     *  id, type, model {group, wheels, wheelRadius, length, height},
     *  laneZ, direction (+1 → east, -1 → west), roadY, startX, wrapMin/wrapMax (both off-screen), timeScale
     */
    constructor({ id, type, model, laneZ, direction = 1, roadY, startX = 0, wrapX = 820, wrapMin = -wrapX, wrapMax = wrapX, timeScale = 1.6 }) {
        this.id = id;
        this.type = type;
        this.model = model;
        this.object = model.group;
        this.direction = direction;
        this.laneZ = laneZ;
        this.roadY = roadY;
        this.wrapMin = wrapMin;
        this.wrapMax = wrapMax;
        this.timeScale = timeScale;

        this.x = startX;
        this.speed = 0;                 // current speed in m/s (scene units / s)
        this.bobPhase = Math.random() * Math.PI * 2;

        this.object.position.set(this.x, roadY, laneZ);
        this.object.rotation.y = direction > 0 ? 0 : Math.PI;
        this.labelAnchor = new THREE.Vector3();
    }

    /**
     * @param {number} dt seconds
     * @param {{speed:number, status:string}} state from VehicleTracker
     */
    update(dt, state) {
        const kmh = state && (state.status === 'moving' || state.status === 'online') ? (state.speed || 0) : 0;
        const target = (kmh / 3.6) * this.timeScale;
        // smooth acceleration / braking (never an instant jump in speed)
        const accel = target > this.speed ? 2.2 : 4.0;
        this.speed += Math.sign(target - this.speed) * Math.min(Math.abs(target - this.speed), accel * dt);

        const dx = this.speed * dt * this.direction;
        this.x += dx;

        // seamless loop, far beyond the fogged ends of the visible bridge
        const span = this.wrapMax - this.wrapMin;
        if (this.x > this.wrapMax) this.x -= span;
        if (this.x < this.wrapMin) this.x += span;

        this.object.position.x = this.x;
        // a hint of suspension movement when driving
        this.bobPhase += dt * (4 + this.speed * .3);
        this.object.position.y = this.roadY + (this.speed > .5 ? Math.sin(this.bobPhase) * .025 : 0);

        // wheels roll with the distance travelled
        const spin = Math.abs(dx) / this.model.wheelRadius;
        for (const w of this.model.wheels) w.rotation.z -= spin;

        this.labelAnchor.set(this.x, this.roadY + this.model.height + 1.2, this.laneZ);
    }

    get worldPosition() {
        return this.object.position;
    }

    dispose() {
        this.object.removeFromParent();
    }
}
