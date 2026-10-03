import * as THREE from 'three';

/**
 * A few birds soaring over the river.
 *
 * Each bird is a tiny body + two wings that flap (with glide pauses) while the
 * flock circles slowly on a wide, lazy loop above the bridge. Very cheap:
 * shared geometry/material, ~3 meshes per bird, no textures.
 */
export class Birds {
    /**
     * @param {THREE.Scene} scene
     * @param {object} opts center {x,y,z} of the loop, radius {x,z}, count, speed (rad/s)
     */
    constructor(scene, {
        center = new THREE.Vector3(-30, 62, -30),
        radius = { x: 120, z: 45 },
        count = 7,
        speed = .07,
        quality = 'high',
    } = {}) {
        this.group = new THREE.Group();
        this.group.name = 'Birds';
        this.center = center;
        this.radius = radius;
        this.speed = speed;
        this.birds = [];

        this.material = new THREE.MeshStandardMaterial({ color: '#2a2e35', roughness: .9, side: THREE.DoubleSide });

        // wing: a swept triangle, root at the origin, tip toward +Z
        const wing = new THREE.BufferGeometry();
        wing.setAttribute('position', new THREE.Float32BufferAttribute([
            .55, 0, 0,     -.45, 0, 0,    -.25, 0, 2.1,     // inner wing
            -.25, 0, 2.1,  .15, 0, 1.2,   .55, 0, 0,
        ], 3));
        wing.computeVertexNormals();
        this.wingGeo = wing;
        this.bodyGeo = new THREE.SphereGeometry(.28, 8, 6);
        this.bodyGeo.scale(2.4, .8, 1);
        this.tailGeo = new THREE.ConeGeometry(.22, .7, 4);
        this.tailGeo.rotateZ(Math.PI / 2);

        const n = quality === 'low' ? Math.min(count, 5) : count;
        // a loose V-formation around the flock centre + a couple of stragglers
        const offsets = [
            [0, 0, 0], [-4, .6, 3.5], [-4, -.4, -3.5], [-8, 1, 7], [-8.5, 0, -7], [-14, 2.5, 2], [-3, 4, 12],
            [-12, -1.5, -12], [-18, 1, 9],
        ];

        for (let i = 0; i < n; i++) {
            const bird = new THREE.Group();
            const body = new THREE.Mesh(this.bodyGeo, this.material);
            const tail = new THREE.Mesh(this.tailGeo, this.material);
            tail.position.x = -.75;
            const left = new THREE.Mesh(this.wingGeo, this.material);
            const right = new THREE.Mesh(this.wingGeo, this.material);
            right.scale.z = -1;                         // mirrored
            const lp = new THREE.Group(); lp.add(left);
            const rp = new THREE.Group(); rp.add(right);
            bird.add(body, tail, lp, rp);
            const size = 1.5 + Math.random() * .5;
            bird.scale.setScalar(size);

            const o = offsets[i % offsets.length];
            this.birds.push({
                obj: bird, lp, rp,
                off: new THREE.Vector3(o[0], o[1], o[2]),
                phase: Math.random() * Math.PI * 2,
                flapSpeed: 7 + Math.random() * 2.5,
                glideSeed: Math.random() * 10,
                bob: Math.random() * Math.PI * 2,
            });
            this.group.add(bird);
        }

        this.angle = Math.random() * Math.PI * 2;
        this.tmp = new THREE.Vector3();
        this.tmp2 = new THREE.Vector3();
        scene.add(this.group);
    }

    /** flock position on the loop at angle a */
    #path(a, out) {
        return out.set(
            this.center.x + Math.cos(a) * this.radius.x,
            this.center.y + Math.sin(a * 2) * 4,
            this.center.z + Math.sin(a) * this.radius.z,
        );
    }

    update(delta, t) {
        this.angle += delta * this.speed;
        const head = this.#path(this.angle, this.tmp);
        const ahead = this.#path(this.angle + .02, this.tmp2);
        const yaw = Math.atan2(-(ahead.z - head.z), ahead.x - head.x);   // heading along the loop
        const bank = -.25;                                                  // leaning into the turn
        const cy = Math.cos(yaw), sy = Math.sin(yaw);

        for (const b of this.birds) {
            // formation offset is in the flock's local frame (x = forward)
            const ox = b.off.x * cy + b.off.z * sy;
            const oz = -b.off.x * sy + b.off.z * cy;
            b.bob += delta;
            b.obj.position.set(head.x + ox, head.y + b.off.y + Math.sin(b.bob * 1.3) * .6, head.z + oz);
            b.obj.rotation.set(bank, yaw, 0, 'YXZ');

            // flap with occasional glides (wings held slightly up)
            const glide = Math.sin(t * .35 + b.glideSeed) > .45;
            b.phase += delta * (glide ? 0 : b.flapSpeed);
            const flap = glide ? .18 : Math.sin(b.phase) * .75 + .1;
            b.lp.rotation.x = -flap;
            b.rp.rotation.x = flap;
        }
    }

    dispose() {
        this.group.removeFromParent();
        this.wingGeo.dispose();
        this.bodyGeo.dispose();
        this.tailGeo.dispose();
        this.material.dispose();
    }
}
