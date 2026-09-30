import * as THREE from 'three';
import { createTreeTexture, createCrossedQuadGeometry, TREE_SPECIES } from './TreeTextures.js';

/**
 * River banks, grass and trees around the bridge.
 *
 * - land masses are extruded irregular shapes (bevelled edges = natural sloping banks)
 * - trees and grass tufts are InstancedMeshes (one draw call per part)
 * - density depends on the quality level
 */

// deterministic pseudo-random so the landscape is identical on every load
function mulberry32(seed) {
    return function () {
        let t = seed += 0x6D2B79F5;
        t = Math.imul(t ^ t >>> 15, t | 1);
        t ^= t + Math.imul(t ^ t >>> 7, t | 61);
        return ((t ^ t >>> 14) >>> 0) / 4294967296;
    };
}

function pointInPolygon(x, z, poly) {
    let inside = false;
    for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
        const [xi, zi] = poly[i], [xj, zj] = poly[j];
        if (((zi > z) !== (zj > z)) && (x < (xj - xi) * (z - zi) / (zj - zi) + xi)) inside = !inside;
    }
    return inside;
}

/** irregular blob outline around an ellipse */
function blob(cx, cz, rx, rz, rand, points = 28, wobble = .16) {
    const out = [];
    for (let i = 0; i < points; i++) {
        const a = (i / points) * Math.PI * 2;
        const r = 1 + (rand() - .5) * wobble * 2;
        out.push([cx + Math.cos(a) * rx * r, cz + Math.sin(a) * rz * r]);
    }
    return out;
}

export class Terrain {
    static GROUND_Y = 3.2;          // top of the land surface

    /**
     * @param {THREE.Scene} scene
     * @param {MaterialLibrary} materials
     * @param {object} opts { quality, keepClear: [{x,z,r}] }
     */
    constructor(scene, materials, { quality = 'high', keepClear = [] } = {}) {
        this.group = new THREE.Group();
        this.group.name = 'Terrain';
        this.geometries = [];
        this.instanced = [];
        this.textures = [];
        this.rand = mulberry32(20240625);        // Padma Bridge opening day
        this.quality = quality;
        this.keepClear = keepClear;

        const grass = materials.grassTexture().clone();
        grass.needsUpdate = true;
        grass.repeat.set(1 / 26, 1 / 26);
        materials.textures.set('grass-land', grass);
        this.landMat = materials.get('land', () => new THREE.MeshStandardMaterial({
            map: grass, color: '#9fc98a', roughness: .95,
        }));
        this.sandMat = materials.standard('sand', { color: '#cdbb92', roughness: 1 });

        // --- land masses -------------------------------------------------
        this.lands = [
            // near bank (monument + flag side), partly under the bridge approach
            { poly: blob(-90, 115, 190, 78, this.rand, 30, .12), trees: 1 },
            // (no far bank / river island: open water all the way to the horizon)
        ];

        for (const land of this.lands) this.#addLand(land);
        this.#addTrees();
        if (quality !== 'low') this.#addGrassTufts();

        scene.add(this.group);
    }

    #geo(g) { this.geometries.push(g); return g; }

    #strip(x0, x1, z0, z1) {
        const pts = [];
        const steps = 40;
        for (let i = 0; i <= steps; i++) {
            const x = x0 + (x1 - x0) * i / steps;
            pts.push([x, z1 + (this.rand() - .5) * 40]);         // uneven river edge
        }
        pts.push([x1, z0], [x0, z0]);
        return pts;
    }

    #addLand({ poly, sandy }) {
        const shape = new THREE.Shape(poly.map(([x, z]) => new THREE.Vector2(x, -z)));
        const geo = this.#geo(new THREE.ExtrudeGeometry(shape, {
            depth: Terrain.GROUND_Y - 1.2,
            bevelEnabled: true,
            bevelThickness: 1.2,
            bevelSize: 9,
            bevelSegments: 2,
            curveSegments: 4,
        }));
        geo.rotateX(-Math.PI / 2);      // extrusion now points up (+Y), shape lies in XZ

        const mesh = new THREE.Mesh(geo, this.landMat);
        mesh.position.y = 0;
        mesh.receiveShadow = true;
        this.group.add(mesh);

        // sandy beach ring at the waterline
        if (sandy || this.quality !== 'low') {
            const beachShape = new THREE.Shape(poly.map(([x, z]) => new THREE.Vector2(x, -z)));
            const beach = this.#geo(new THREE.ExtrudeGeometry(beachShape, {
                depth: .4, bevelEnabled: true, bevelThickness: .6, bevelSize: 16, bevelSegments: 1, curveSegments: 4,
            }));
            beach.rotateX(-Math.PI / 2);
            const b = new THREE.Mesh(beach, this.sandMat);
            b.position.y = -.5;
            b.receiveShadow = true;
            this.group.add(b);
        }
    }

    #isClear(x, z) {
        for (const c of this.keepClear) {
            if ((x - c.x) ** 2 + (z - c.z) ** 2 < c.r * c.r) return false;
        }
        return Math.abs(z) > 26;        // never under the (widened) bridge deck
    }

    #samplePoints(poly, count, margin = 12) {
        const xs = poly.map(p => p[0]), zs = poly.map(p => p[1]);
        const minX = Math.min(...xs) + margin, maxX = Math.max(...xs) - margin;
        const minZ = Math.min(...zs) + margin, maxZ = Math.max(...zs) - margin;
        const pts = [];
        let guard = 0;
        while (pts.length < count && guard++ < count * 40) {
            const x = minX + this.rand() * (maxX - minX);
            const z = minZ + this.rand() * (maxZ - minZ);
            if (pointInPolygon(x, z, poly) && this.#isClear(x, z)) pts.push([x, z]);
        }
        return pts;
    }

    #addTrees() {
        const density = { low: .35, medium: .7, high: 1 }[this.quality] ?? 1;
        const spots = [];
        for (const land of this.lands) {
            const n = Math.round((land.far ? 280 : land.sandy ? 26 : 70) * density);
            for (const p of this.#samplePoints(land.poly, n)) spots.push({ p, far: !!land.far });
        }

        // photo-like painted sprites on crossed quads (one draw call per species)
        const mix = [['broadleaf', .5], ['tall', .28], ['palm', .22]];
        const buckets = Object.fromEntries(mix.map(([k]) => [k, []]));
        for (const s of spots) {
            let t = this.rand(), species = mix[0][0];
            for (const [k, w] of mix) { if ((t -= w) <= 0) { species = k; break; } species = k; }
            buckets[species].push(s);
        }

        this.ownMaterials = this.ownMaterials || [];
        const m = new THREE.Matrix4(), q = new THREE.Quaternion(), sc = new THREE.Vector3(), pos = new THREE.Vector3();
        const up = new THREE.Vector3(0, 1, 0);
        const color = new THREE.Color();
        const shadows = this.quality === 'high';

        mix.forEach(([species], si) => {
            const list = buckets[species];
            if (!list.length) return;
            const tex = createTreeTexture(species, 20240625 + si * 17);
            this.textures.push(tex);
            const aspect = TREE_SPECIES[species].aspect;
            const geo = this.#geo(createCrossedQuadGeometry(aspect, 3));
            const mat = new THREE.MeshLambertMaterial({ map: tex, alphaTest: .45, side: THREE.DoubleSide });
            this.ownMaterials.push(mat);

            const mesh = new THREE.InstancedMesh(geo, mat, list.length);
            list.forEach(({ p: [x, z], far }, i) => {
                const base = species === 'palm' ? 17 : species === 'tall' ? 19 : 15;
                const h = base * (far ? 1.15 : 1) * (.8 + this.rand() * .45);
                q.setFromAxisAngle(up, this.rand() * Math.PI);
                m.compose(pos.set(x, Terrain.GROUND_Y - .2, z), q, sc.set(h, h, h));
                mesh.setMatrixAt(i, m);
                // subtle per-tree colour variation (tint multiplies the painted texture)
                color.setHSL(.25 + (this.rand() - .5) * .05, .15, .82 + this.rand() * .18);
                mesh.setColorAt(i, color);
            });
            mesh.instanceMatrix.needsUpdate = true;
            if (mesh.instanceColor) mesh.instanceColor.needsUpdate = true;
            mesh.castShadow = shadows;
            mesh.receiveShadow = false;
            this.group.add(mesh);
            this.instanced.push(mesh);
        });
    }

    #addGrassTufts() {
        const near = this.lands[0];
        const pts = this.#samplePoints(near.poly, this.quality === 'high' ? 900 : 450, 6);
        const geo = this.#geo(new THREE.ConeGeometry(.35, 1.4, 4));
        geo.translate(0, .7, 0);
        const mat = new THREE.MeshStandardMaterial({ color: '#ffffff', roughness: 1 });
        this.ownMaterials.push(mat);

        const tufts = new THREE.InstancedMesh(geo, mat, pts.length);
        const m = new THREE.Matrix4(), q = new THREE.Quaternion(), s = new THREE.Vector3(), p = new THREE.Vector3();
        const color = new THREE.Color();
        pts.forEach(([x, z], i) => {
            const k = .6 + this.rand() * .9;
            q.setFromAxisAngle(new THREE.Vector3(0, 1, 0), this.rand() * Math.PI);
            m.compose(p.set(x, Terrain.GROUND_Y, z), q, s.set(k, k * (.8 + this.rand() * .8), k));
            tufts.setMatrixAt(i, m);
            color.setHSL(.26 + this.rand() * .06, .45 + this.rand() * .2, .28 + this.rand() * .12);
            tufts.setColorAt(i, color);
        });
        tufts.instanceMatrix.needsUpdate = true;
        if (tufts.instanceColor) tufts.instanceColor.needsUpdate = true;
        this.group.add(tufts);
        this.instanced.push(tufts);
    }

    dispose() {
        this.group.removeFromParent();
        this.instanced.forEach(i => i.dispose());
        this.geometries.forEach(g => g.dispose());
        (this.ownMaterials || []).forEach(m => m.dispose());
        this.textures.forEach(t => t.dispose());
    }
}
