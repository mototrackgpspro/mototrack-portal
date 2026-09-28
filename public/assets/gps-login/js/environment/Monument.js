import * as THREE from 'three';

/**
 * Jatiyo Smriti Soudho (National Martyrs' Memorial, Savar).
 *
 * Seven folded isosceles-triangle walls, nested one behind another:
 * the central one is the tallest and narrowest, the outer ones get shorter and wider,
 * which gives the monument its well-known layered silhouette.
 * Includes the stepped platform, surrounding lawn and a small reflecting pool.
 *
 * Replaceable with `public/assets/3d/monument.glb` (see ModelLoader).
 */
export class Monument {
    constructor(scene, materials, { position = new THREE.Vector3(), rotationY = 0, groundY = 0, quality = 'high' } = {}) {
        this.group = new THREE.Group();
        this.group.name = 'SmritiSoudho';
        this.geometries = [];

        const concrete = materials.get('monument-concrete', () => new THREE.MeshStandardMaterial({
            color: '#d8d2c6', roughness: .78, metalness: 0, side: THREE.DoubleSide,
        }));
        const stone = materials.standard('monument-stone', { color: '#c3b9a8', roughness: .9 });
        const lawn = materials.standard('monument-lawn', { color: '#5f9b45', roughness: 1 });
        const pool = materials.get('monument-pool', () => new THREE.MeshStandardMaterial({
            color: '#2d5f73', roughness: .08, metalness: .6,
        }));

        // --- lawn + stepped platform ------------------------------------
        const lawnMesh = new THREE.Mesh(this.#geo(new THREE.CylinderGeometry(46, 48, .6, 40)), lawn);
        lawnMesh.position.y = groundY + .3;
        lawnMesh.receiveShadow = true;
        this.group.add(lawnMesh);

        [[30, 22, .8], [26, 18, .8], [22, 15, .8]].forEach(([w, d, h], i) => {
            const step = new THREE.Mesh(this.#geo(new THREE.BoxGeometry(w, h, d)), stone);
            step.position.y = groundY + .6 + h / 2 + i * h;
            step.receiveShadow = true;
            step.castShadow = quality === 'high';
            this.group.add(step);
        });
        const baseY = groundY + .6 + 3 * .8;

        // reflecting pool in front
        const poolMesh = new THREE.Mesh(this.#geo(new THREE.BoxGeometry(10, .3, 22)), pool);
        poolMesh.position.set(0, groundY + .7, 30);
        this.group.add(poolMesh);
        const rim = new THREE.Mesh(this.#geo(new THREE.BoxGeometry(12, .5, 24)), stone);
        rim.position.set(0, groundY + .55, 30);
        this.group.add(rim);

        // --- the seven folded triangular walls ---------------------------
        // index 0 = centre (tallest). [height, half base width]
        const layers = [[34, 4.6], [28, 7], [22.5, 9.4], [17, 11.8]];
        const walls = [];            // [depthOffset, height, halfWidth]
        walls.push([0, ...layers[0]]);
        for (let i = 1; i < layers.length; i++) {
            walls.push([-i * 2.6, ...layers[i]]);     // behind
            walls.push([ i * 2.6, ...layers[i]]);     // in front
        }

        const wallGeo = this.#geo(this.#foldedTriangle());
        for (const [dz, h, hw] of walls) {
            const w = new THREE.Mesh(wallGeo, concrete);
            w.scale.set(hw, h, 1);
            w.position.set(0, baseY, dz);
            w.castShadow = true;
            w.receiveShadow = true;
            this.group.add(w);
        }

        this.group.position.copy(position);
        this.group.rotation.y = rotationY;
        scene.add(this.group);
    }

    #geo(g) { this.geometries.push(g); return g; }

    /**
     * Unit folded triangle: apex at (0,1,0), base corners at (±1,0,0),
     * folded along the vertical centre line so the base centre sits .9 units back
     * (a shallow chevron in plan, like the real walls). Has a little thickness.
     */
    #foldedTriangle() {
        const fold = .9, t = .35;
        const A = [0, 1, 0], L = [-1, 0, 0], R = [1, 0, 0], C = [0, 0, -fold];
        const Ab = [0, 1, -t], Lb = [-1, 0, -t], Rb = [1, 0, -t], Cb = [0, 0, -fold - t];
        const v = [];
        const tri = (a, b, c) => v.push(...a, ...b, ...c);
        // front faces
        tri(A, L, C); tri(A, C, R);
        // back faces
        tri(Ab, Cb, Lb); tri(Ab, Rb, Cb);
        // outer slanted edges
        tri(A, Ab, L); tri(Ab, Lb, L);
        tri(A, R, Ab); tri(Ab, R, Rb);

        const g = new THREE.BufferGeometry();
        g.setAttribute('position', new THREE.Float32BufferAttribute(v, 3));
        g.computeVertexNormals();
        return g;
    }

    dispose() {
        this.group.removeFromParent();
        this.geometries.forEach(g => g.dispose());
    }
}
