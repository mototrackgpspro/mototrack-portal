import * as THREE from 'three';

/**
 * Waving Bangladesh flag on a pole.
 * Light CPU cloth animation: a few hundred vertices displaced with travelling waves
 * whose amplitude grows away from the pole (the hoist edge stays attached).
 */
export class FlagAnimation {
    constructor(scene, materials, { position = new THREE.Vector3(), poleHeight = 22, flagLength = 8.4, quality = 'high' } = {}) {
        this.group = new THREE.Group();
        this.group.name = 'BangladeshFlag';
        this.geometries = [];

        const poleMat = materials.standard('flagpole', { color: '#e3e6ea', roughness: .35, metalness: .7 });
        const pole = new THREE.Mesh(this.#geo(new THREE.CylinderGeometry(.16, .22, poleHeight, 10)), poleMat);
        pole.position.y = poleHeight / 2;
        pole.castShadow = true;
        const finial = new THREE.Mesh(this.#geo(new THREE.SphereGeometry(.34, 12, 8)), poleMat);
        finial.position.y = poleHeight + .25;
        const base = new THREE.Mesh(this.#geo(new THREE.CylinderGeometry(1.1, 1.3, .8, 12)),
            materials.standard('monument-stone', { color: '#c3b9a8', roughness: .9 }));
        base.position.y = .4;
        this.group.add(pole, finial, base);

        // flag cloth: 10:6 ratio
        const h = flagLength * .6;
        const segX = quality === 'low' ? 16 : 28, segY = quality === 'low' ? 8 : 14;
        this.clothGeo = this.#geo(new THREE.PlaneGeometry(flagLength, h, segX, segY));
        this.clothGeo.translate(flagLength / 2, 0, 0);          // hoist edge at x = 0 (the pole)
        this.rest = Float32Array.from(this.clothGeo.attributes.position.array);
        this.flagLength = flagLength;

        const flagMat = materials.get('flag', () => new THREE.MeshStandardMaterial({
            map: materials.flagTexture(), side: THREE.DoubleSide, roughness: .85,
        }));
        this.cloth = new THREE.Mesh(this.clothGeo, flagMat);
        this.cloth.position.set(.2, poleHeight - h / 2 - .4, 0);
        this.cloth.castShadow = quality === 'high';
        this.group.add(this.cloth);

        this.group.position.copy(position);
        scene.add(this.group);
        this.frame = 0;
    }

    #geo(g) { this.geometries.push(g); return g; }

    update(delta, elapsed) {
        // normals are the costly part — recompute every other frame
        this.frame++;
        const pos = this.clothGeo.attributes.position;
        const a = pos.array, r = this.rest, L = this.flagLength;
        const t = elapsed;
        for (let i = 0; i < a.length; i += 3) {
            const x = r[i], y = r[i + 1];
            const k = x / L;                                 // 0 at the pole, 1 at the fly end
            const wave = Math.sin(x * .9 - t * 5.2 + y * .35) * .55
                       + Math.sin(x * 1.7 - t * 7.9) * .18;
            a[i + 2] = wave * k * (0.9 + .1 * Math.sin(t * .7));        // flutter
            a[i + 1] = y - k * k * .45 + Math.sin(x * .8 - t * 4.1) * .08 * k; // slight droop
            a[i] = x - Math.abs(wave) * k * .12;                          // cloth pulls in as it waves
        }
        pos.needsUpdate = true;
        if (this.frame % 2 === 0) this.clothGeo.computeVertexNormals();
    }

    dispose() {
        this.group.removeFromParent();
        this.geometries.forEach(g => g.dispose());
    }
}
