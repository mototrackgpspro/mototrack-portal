import * as THREE from 'three';

/**
 * Procedural Padma Multipurpose Bridge.
 *
 * Modelled after the real structure: a double-deck steel Warren-truss bridge —
 * 4-lane road on the top deck, railway on the lower deck inside the truss —
 * carried by large concrete piers with pier caps.
 *
 * Performance: every truss member (chords, verticals, diagonals, cross beams)
 * is one instance of a single InstancedMesh -> a handful of draw calls in total.
 *
 * If `public/assets/3d/padma-bridge.glb` is provided, GPSScene uses that instead
 * and only the road metrics below are used for vehicle placement.
 */
export class PadmaBridge {
    /** Shared metrics (world units ≈ metres) used by vehicles and camera. */
    static METRICS = {
        length: 1800,          // bridge runs along X from -900 to +900
        roadY: 25,             // top of the road surface
        roadHalfWidth: 15.5,   // 4 wide lanes + shoulders + median
        lanes: [-11.2, -4.1, 4.1, 11.2], // lane centre Z positions (+Z = toward the camera)
        deckHalfWidth: 18,     // concrete deck incl. walkways
        trussHalfWidth: 17.8,  // steel truss planes
        railY: 14.45,          // top of the rails on the lower (railway) deck
        tracks: [-3.4, 3.4],   // centre Z of the two railway tracks
        span: 75,              // pier spacing
        trussBottomY: 13,
    };

    constructor(scene, materials, { quality = 'high' } = {}) {
        this.group = new THREE.Group();
        this.group.name = 'PadmaBridge';
        this.geometries = [];
        this.materials = materials;
        this.quality = quality;

        this.#buildDeck();
        this.#buildTruss();
        this.#buildPiers();
        this.#buildStreetLights();

        scene.add(this.group);
    }

    #geo(g) { this.geometries.push(g); return g; }

    /* ------------------------------------------------------------------ */
    #buildDeck() {
        const M = PadmaBridge.METRICS;
        const mats = this.materials;

        const concrete = mats.standard('concrete', { color: '#b9b4a8', roughness: .85, metalness: 0 });
        const barrier  = mats.standard('barrier',  { color: '#d9d5cb', roughness: .7 });

        // road slab
        const slab = new THREE.Mesh(this.#geo(new THREE.BoxGeometry(M.length, 1.3, M.deckHalfWidth * 2)), concrete);
        slab.position.y = M.roadY - .65;
        slab.castShadow = true;
        slab.receiveShadow = true;
        this.group.add(slab);

        // asphalt with lane markings
        const roadTex = mats.roadTexture().clone();
        roadTex.needsUpdate = true;
        roadTex.repeat.set(M.length / 40, 1);
        mats.textures.set('road-bridge', roadTex);
        const asphalt = mats.get('asphalt', () => new THREE.MeshStandardMaterial({ map: roadTex, roughness: .88, metalness: 0 }));
        const road = new THREE.Mesh(this.#geo(new THREE.PlaneGeometry(M.length, M.roadHalfWidth * 2)), asphalt);
        road.rotation.x = -Math.PI / 2;
        road.position.y = M.roadY + .01;
        road.receiveShadow = true;
        this.group.add(road);

        // raised walkways on both sides of the carriageway
        const walkMat = mats.standard('walkway', { color: '#a8a39a', roughness: .9 });
        const walkW = M.deckHalfWidth - M.roadHalfWidth - .45;
        const walkGeo = this.#geo(new THREE.BoxGeometry(M.length, .35, walkW));
        const kerbGeo = this.#geo(new THREE.BoxGeometry(M.length, .4, .3));
        const kerbMat = mats.standard('kerb', { color: '#e8e4da', roughness: .6 });
        for (const s of [-1, 1]) {
            const w = new THREE.Mesh(walkGeo, walkMat);
            w.position.set(0, M.roadY + .17, s * (M.roadHalfWidth + walkW / 2));
            w.receiveShadow = true;
            this.group.add(w);
            const k = new THREE.Mesh(kerbGeo, kerbMat);
            k.position.set(0, M.roadY + .2, s * (M.roadHalfWidth + .15));
            this.group.add(k);
        }

        // parapets + median barrier
        const parapetGeo = this.#geo(new THREE.BoxGeometry(M.length, 1.1, .45));
        for (const z of [-(M.deckHalfWidth - .2), M.deckHalfWidth - .2]) {
            const p = new THREE.Mesh(parapetGeo, barrier);
            p.position.set(0, M.roadY + .55, z);
            p.castShadow = this.quality === 'high';
            this.group.add(p);
        }
        const median = new THREE.Mesh(this.#geo(new THREE.BoxGeometry(M.length, .8, .6)), barrier);
        median.position.set(0, M.roadY + .4, 0);
        this.group.add(median);

        // lower (railway) deck inside the truss
        const railDeck = new THREE.Mesh(this.#geo(new THREE.BoxGeometry(M.length, .9, 16)), concrete);
        railDeck.position.y = M.trussBottomY + .45;
        railDeck.receiveShadow = true;
        this.group.add(railDeck);

        const rail = mats.standard('rail', { color: '#6b6f75', roughness: .4, metalness: .8 });
        const railGeo = this.#geo(new THREE.BoxGeometry(M.length, .22, .16));
        // ballast bed + sleepers under each track
        const ballast = mats.standard('ballast', { color: '#7b746b', roughness: 1 });
        const bedGeo = this.#geo(new THREE.BoxGeometry(M.length, .3, 3.6));
        for (const tz of M.tracks) {
            const bed = new THREE.Mesh(bedGeo, ballast);
            bed.position.set(0, M.trussBottomY + 1.05, tz);
            bed.receiveShadow = true;
            this.group.add(bed);
            for (const dz of [-.72, .72]) {
                const r = new THREE.Mesh(railGeo, rail);
                r.position.set(0, M.railY - .11, tz + dz);
                this.group.add(r);
            }
        }
    }

    /* ------------------------------------------------------------------ */
    #buildTruss() {
        const M = PadmaBridge.METRICS;
        const steel = this.materials.standard('steel', { color: '#c9ced3', roughness: .45, metalness: .55 });

        const topY = M.roadY - 1.35;
        const botY = M.trussBottomY;
        const panel = 12.5;
        const half = M.length / 2;
        const sides = [-M.trussHalfWidth, M.trussHalfWidth];

        const members = [];     // [from, to, thickness]
        const addMember = (a, b, t) => members.push([a, b, t]);

        for (const z of sides) {
            // chords
            addMember(new THREE.Vector3(-half, topY, z), new THREE.Vector3(half, topY, z), 1.3);
            addMember(new THREE.Vector3(-half, botY, z), new THREE.Vector3(half, botY, z), 1.4);

            for (let x = -half, i = 0; x < half; x += panel, i++) {
                // Warren diagonals (alternating direction) + verticals
                const x2 = x + panel;
                if (i % 2 === 0) addMember(new THREE.Vector3(x, botY, z), new THREE.Vector3(x2, topY, z), .95);
                else             addMember(new THREE.Vector3(x, topY, z), new THREE.Vector3(x2, botY, z), .95);
                addMember(new THREE.Vector3(x, botY, z), new THREE.Vector3(x, topY, z), .7);
            }
        }
        // bottom cross beams + lateral bracing under the rail deck
        for (let x = -half; x <= half; x += panel) {
            addMember(new THREE.Vector3(x, botY, sides[0]), new THREE.Vector3(x, botY, sides[1]), .8);
        }
        // top portal struts every other panel (under the road slab)
        for (let x = -half; x <= half; x += panel * 2) {
            addMember(new THREE.Vector3(x, topY - .6, sides[0]), new THREE.Vector3(x, topY - .6, sides[1]), .6);
        }

        const unit = this.#geo(new THREE.BoxGeometry(1, 1, 1));
        const mesh = new THREE.InstancedMesh(unit, steel, members.length);
        const m = new THREE.Matrix4(), q = new THREE.Quaternion(), s = new THREE.Vector3(), mid = new THREE.Vector3(), dir = new THREE.Vector3();
        const up = new THREE.Vector3(0, 1, 0);

        members.forEach(([a, b, t], i) => {
            dir.subVectors(b, a);
            const len = dir.length();
            dir.normalize();
            q.setFromUnitVectors(up, dir);
            mid.addVectors(a, b).multiplyScalar(.5);
            s.set(t, len, t);
            m.compose(mid, q, s);
            mesh.setMatrixAt(i, m);
        });
        mesh.instanceMatrix.needsUpdate = true;
        mesh.castShadow = true;
        mesh.receiveShadow = this.quality === 'high';
        this.group.add(mesh);
    }

    /* ------------------------------------------------------------------ */
    #buildPiers() {
        const M = PadmaBridge.METRICS;
        const pierMat = this.materials.standard('pier', { color: '#a9a498', roughness: .9 });

        // tapered octagonal column + pier cap, instanced along the river
        const columnGeo = this.#geo(new THREE.CylinderGeometry(2.1, 2.9, 17, 8));
        const capGeo = this.#geo(new THREE.BoxGeometry(6, 2.4, M.deckHalfWidth * 2 + 4));
        const footGeo = this.#geo(new THREE.CylinderGeometry(4.2, 4.6, 2, 10));

        const xs = [];
        for (let x = -M.length / 2 + M.span / 2; x < M.length / 2; x += M.span) xs.push(x);

        const columns = new THREE.InstancedMesh(columnGeo, pierMat, xs.length * 2);
        const caps = new THREE.InstancedMesh(capGeo, pierMat, xs.length);
        const feet = new THREE.InstancedMesh(footGeo, pierMat, xs.length * 2);
        const m = new THREE.Matrix4();

        xs.forEach((x, i) => {
            [-11.5, 11.5].forEach((z, k) => {
                m.makeTranslation(x, 3.5, z);             // from y=-5 (under water) to y=12
                columns.setMatrixAt(i * 2 + k, m);
                m.makeTranslation(x, .3, z);              // pile cap at the waterline
                feet.setMatrixAt(i * 2 + k, m);
            });
            m.makeTranslation(x, M.trussBottomY - 1.3, 0);
            caps.setMatrixAt(i, m);
        });

        for (const im of [columns, caps, feet]) {
            im.instanceMatrix.needsUpdate = true;
            im.castShadow = true;
            this.group.add(im);
        }
    }

    /* ------------------------------------------------------------------ */
    #buildStreetLights() {
        const M = PadmaBridge.METRICS;
        const poleMat = this.materials.standard('pole', { color: '#8d949b', roughness: .5, metalness: .6 });
        const lampMat = this.materials.get('lamp', () => new THREE.MeshStandardMaterial({
            color: '#fff7e0', emissive: '#ffe9b0', emissiveIntensity: .6, roughness: .3,
        }));

        const step = 50;
        const xs = [];
        for (let x = -M.length / 2 + 10; x < M.length / 2; x += step) xs.push(x);

        const poleGeo = this.#geo(new THREE.CylinderGeometry(.14, .2, 10, 6));
        const armGeo = this.#geo(new THREE.BoxGeometry(.14, .14, 8.4));
        const lampGeo = this.#geo(new THREE.BoxGeometry(.9, .28, .5));

        const poles = new THREE.InstancedMesh(poleGeo, poleMat, xs.length);
        const arms = new THREE.InstancedMesh(armGeo, poleMat, xs.length);
        const lamps = new THREE.InstancedMesh(lampGeo, lampMat, xs.length * 2);
        const m = new THREE.Matrix4();

        xs.forEach((x, i) => {
            m.makeTranslation(x, M.roadY + 5.8, 0); poles.setMatrixAt(i, m);
            m.makeTranslation(x, M.roadY + 10.7, 0); arms.setMatrixAt(i, m);
            m.makeTranslation(x, M.roadY + 10.55, -4.1); lamps.setMatrixAt(i * 2, m);
            m.makeTranslation(x, M.roadY + 10.55, 4.1); lamps.setMatrixAt(i * 2 + 1, m);
        });
        for (const im of [poles, arms, lamps]) {
            im.instanceMatrix.needsUpdate = true;
            this.group.add(im);
        }
    }

    dispose() {
        this.group.removeFromParent();
        this.group.traverse(o => { if (o.isInstancedMesh) o.dispose(); });
        this.geometries.forEach(g => g.dispose());
    }
}
