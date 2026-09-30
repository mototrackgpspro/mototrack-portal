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

        // fair-faced concrete with faint formwork lines, flat shaded so every fold reads crisply
        const concreteTex = materials.concreteTexture();
        const concrete = materials.get('monument-concrete', () => new THREE.MeshStandardMaterial({
            color: '#e2dccf', map: concreteTex, roughness: .82, metalness: 0, side: THREE.DoubleSide, flatShading: true,
        }));
        const brick = materials.standard('monument-brick', { color: '#9a4a35', roughness: .95 });
        const brickLight = materials.standard('monument-brick-light', { color: '#b8634a', roughness: .95 });
        const stone = materials.standard('monument-stone', { color: '#cfc6b6', roughness: .9 });
        const lawn = materials.standard('monument-lawn', { color: '#5f9b45', roughness: 1 });
        const pool = materials.get('monument-pool', () => new THREE.MeshStandardMaterial({
            color: '#2c5d72', roughness: .06, metalness: .65,
        }));

        // --- lawn + red-brick plaza and stepped platform (as at Savar) -----
        const lawnMesh = new THREE.Mesh(this.#geo(new THREE.CylinderGeometry(46, 48, .6, 48)), lawn);
        lawnMesh.position.y = groundY + .3;
        lawnMesh.receiveShadow = true;
        this.group.add(lawnMesh);

        const plaza = new THREE.Mesh(this.#geo(new THREE.BoxGeometry(44, .3, 50)), brick);
        plaza.position.y = groundY + .75;
        plaza.receiveShadow = true;
        this.group.add(plaza);

        [[34, 42, .7], [30, 38, .7], [26, 34, .7]].forEach(([w, d, h], i) => {
            const step = new THREE.Mesh(this.#geo(new THREE.BoxGeometry(w, h, d)), brickLight);
            step.position.y = groundY + .92 + h / 2 + i * (h + .02);
            step.receiveShadow = true;
            step.castShadow = quality === 'high';
            this.group.add(step);
        });
        const baseY = groundY + .92 + 3 * .72 + .03;   // walls start just above the top step (no shared faces)

        // reflecting pool with stone rim in front + paved path
        const rim = new THREE.Mesh(this.#geo(new THREE.BoxGeometry(13, .6, 26)), stone);
        rim.position.set(0, groundY + .75, 38);      // top at +1.05, above the plaza
        this.group.add(rim);
        const poolMesh = new THREE.Mesh(this.#geo(new THREE.BoxGeometry(11, .3, 24)), pool);
        poolMesh.position.set(0, groundY + 1.0, 38); // water top at +1.15
        this.group.add(poolMesh);
        for (const sx of [-8.2, 8.2]) {
            const path = new THREE.Mesh(this.#geo(new THREE.BoxGeometry(3, .2, 30)), brickLight);
            path.position.set(sx, groundY + 1.0, 38);
            path.receiveShadow = true;
            this.group.add(path);
        }

        // --- the seven folded triangular walls ---------------------------
        // Jatiyo Smriti Soudho: 7 pairs of thin concrete triangles, each folded along its
        // centre line with the crease pointing forward. The middle one is the tallest and
        // slimmest; the others step down in height and widen, spaced front to back.
        // [height, half base width]; index 0 = the central (tallest) wall
        const layers = [[36, 4.2], [30, 6.6], [24.5, 9.0], [19, 11.4]];
        const walls = [];            // [depthOffset, height, halfWidth]
        walls.push([0, ...layers[0]]);
        const spacing = 4.4;
        for (let i = 1; i < layers.length; i++) {
            walls.push([-i * spacing, ...layers[i]]);     // behind
            walls.push([ i * spacing, ...layers[i]]);     // in front
        }

        for (const [dz, h, hw] of walls) {
            // deeper fold on the slim central walls, flatter on the wide outer ones
            const fold = hw * .62;
            const w = new THREE.Mesh(this.#geo(this.#foldedWall(hw, h, fold, .55)), concrete);
            w.position.set(0, baseY, dz - 3);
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
     * One folded triangular wall: apex at (0,h,0), base corners at (±hw,0,0) and the
     * crease running from the apex down to (0,0,+fold), so the fold points toward the
     * viewer like the real walls. `t` = wall thickness (back face offset along -Z).
     */
    #foldedWall(hw, h, fold, t) {
        const A = [0, h, 0], L = [-hw, 0, 0], R = [hw, 0, 0], C = [0, 0, fold];
        const Ab = [0, h - t * 1.5, -t], Lb = [-hw + t, 0, -t], Rb = [hw - t, 0, -t], Cb = [0, 0, fold - t];
        const v = [], uv = [];
        const tri = (a, b, c) => {
            v.push(...a, ...b, ...c);
            // simple planar mapping: texture tiles every ~8 m
            for (const p of [a, b, c]) uv.push((p[0] + p[2]) / 8, p[1] / 8);
        };
        // front faces (either side of the crease)
        tri(A, L, C); tri(A, C, R);
        // back faces
        tri(Ab, Cb, Lb); tri(Ab, Rb, Cb);
        // slanted outer edges
        tri(A, Ab, L); tri(Ab, Lb, L);
        tri(A, R, Ab); tri(Ab, R, Rb);
        // bottom
        tri(L, Lb, C); tri(Lb, Cb, C); tri(C, Cb, R); tri(Cb, Rb, R);

        const g = new THREE.BufferGeometry();
        g.setAttribute('position', new THREE.Float32BufferAttribute(v, 3));
        g.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2));
        g.computeVertexNormals();
        return g;
    }

    dispose() {
        this.group.removeFromParent();
        this.geometries.forEach(g => g.dispose());
    }
}
