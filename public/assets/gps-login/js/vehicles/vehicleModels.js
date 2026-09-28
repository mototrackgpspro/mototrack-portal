import * as THREE from 'three';

/**
 * Procedural fallback models (used when no GLB is supplied).
 * All models face +X (front) and sit on y = 0. Geometries and materials are shared.
 */

let shared = null;

function sharedParts(materials) {
    if (shared) return shared;
    const box = new THREE.BoxGeometry(1, 1, 1);
    const wheel = new THREE.CylinderGeometry(1, 1, 1, 14);
    wheel.rotateX(Math.PI / 2);              // axle along Z
    shared = {
        box, wheel,
        geometries: [box, wheel],
        glass: materials.standard('v-glass', { color: '#1d2a36', roughness: .15, metalness: .6 }),
        tyre: materials.standard('v-tyre', { color: '#16181b', roughness: .9 }),
        rim: materials.standard('v-rim', { color: '#b8bec5', roughness: .35, metalness: .8 }),
        chassis: materials.standard('v-chassis', { color: '#2a2d31', roughness: .8 }),
        head: materials.get('v-headlight', () => new THREE.MeshStandardMaterial({
            color: '#fffbe8', emissive: '#fff3c4', emissiveIntensity: 1.6,
        })),
        tail: materials.get('v-taillight', () => new THREE.MeshStandardMaterial({
            color: '#ff4d4d', emissive: '#ff1f1f', emissiveIntensity: 1.3,
        })),
    };
    return shared;
}

export function disposeSharedVehicleParts() {
    if (!shared) return;
    shared.geometries.forEach(g => g.dispose());
    shared = null;
}

function part(group, geo, mat, [sx, sy, sz], [x, y, z], shadow = true) {
    const m = new THREE.Mesh(geo, mat);
    m.scale.set(sx, sy, sz);
    m.position.set(x, y, z);
    m.castShadow = shadow;
    group.add(m);
    return m;
}

function wheels(group, p, positions, radius, width) {
    const list = [];
    for (const [x, z] of positions) {
        const tyre = part(group, p.wheel, p.tyre, [radius, radius, width], [x, radius, z]);
        part(group, p.wheel, p.rim, [radius * .55, radius * .55, width + .04], [x, radius, z], false);
        list.push(tyre);
    }
    return list;
}

function lights(group, p, { length, width, headY, tailY, headH = .28, tailH = .35 }) {
    const hx = length / 2 + .02, tx = -length / 2 - .02, zOff = width / 2 - .35;
    for (const s of [-1, 1]) {
        part(group, p.box, p.head, [.08, headH, .45], [hx, headY, s * zOff], false);
        part(group, p.box, p.tail, [.08, tailH, .32], [tx, tailY, s * zOff], false);
    }
}

/* ------------------------------------------------------------------ */
export function buildBus(materials, color = '#1f7a5a') {
    const p = sharedParts(materials);
    const g = new THREE.Group();
    const L = 12, W = 2.5, H = 3.2, clear = .55;

    const body = materials.standard(`bus-body-${color}`, { color, roughness: .45, metalness: .25 });
    const stripe = materials.standard('bus-stripe', { color: '#f2f2ee', roughness: .5 });
    const roof = materials.standard('bus-roof', { color: '#e9ece8', roughness: .6 });

    part(g, p.box, body, [L, H - .5, W], [0, clear + (H - .5) / 2, 0]);
    part(g, p.box, roof, [L - .3, .5, W - .1], [0, clear + H - .25, 0]);
    part(g, p.box, stripe, [L + .02, .28, W + .02], [0, clear + .75, 0], false);
    // window band + windscreen
    part(g, p.box, p.glass, [L - 1.6, 1.05, W + .04], [-.3, clear + 2.05, 0], false);
    part(g, p.box, p.glass, [.1, 1.5, W - .25], [L / 2 + .01, clear + 1.95, 0], false);
    part(g, p.box, p.chassis, [L - .4, .4, W - .2], [0, clear - .05, 0], false);

    const w = wheels(g, p, [[L / 2 - 2.2, W / 2 - .15], [L / 2 - 2.2, -W / 2 + .15], [-L / 2 + 2.6, W / 2 - .15], [-L / 2 + 2.6, -W / 2 + .15]], .55, .38);
    lights(g, p, { length: L, width: W, headY: clear + .55, tailY: clear + .9 });
    return { group: g, wheels: w, wheelRadius: .55, length: L, height: H + clear };
}

export function buildTruck(materials, color = '#d9822b') {
    const p = sharedParts(materials);
    const g = new THREE.Group();
    const L = 10, W = 2.45, clear = .6;

    const cab = materials.standard('truck-cab', { color: '#c8342b', roughness: .45, metalness: .3 });
    const cargo = materials.standard(`truck-cargo-${color}`, { color, roughness: .7 });
    const trim = materials.standard('truck-trim', { color: '#3c4a5c', roughness: .6 });

    // cab (front)
    part(g, p.box, cab, [2.3, 2.3, W], [L / 2 - 1.15, clear + 1.15, 0]);
    part(g, p.box, p.glass, [.08, 1.0, W - .3], [L / 2 + .01, clear + 1.65, 0], false);
    part(g, p.box, p.glass, [1.2, .8, W + .03], [L / 2 - 1.0, clear + 1.7, 0], false);
    // cargo body (typical Bangladeshi open/covered goods truck)
    part(g, p.box, cargo, [L - 2.6, 2.8, W + .05], [-1.3, clear + 1.55, 0]);
    part(g, p.box, trim, [L - 2.55, .25, W + .1], [-1.3, clear + 2.95, 0], false);
    part(g, p.box, trim, [L - 2.55, .2, W + .1], [-1.3, clear + .25, 0], false);
    part(g, p.box, p.chassis, [L - .3, .45, W - .3], [0, clear - .05, 0], false);

    const w = wheels(g, p, [[L / 2 - 1.2, W / 2 - .1], [L / 2 - 1.2, -W / 2 + .1], [-L / 2 + 1.9, W / 2 - .1], [-L / 2 + 1.9, -W / 2 + .1], [-L / 2 + 3.1, W / 2 - .1], [-L / 2 + 3.1, -W / 2 + .1]], .58, .4);
    lights(g, p, { length: L, width: W, headY: clear + .5, tailY: clear + .45 });
    return { group: g, wheels: w, wheelRadius: .58, length: L, height: 3 + clear };
}

export function buildCar(materials, color = '#e9edf2') {
    const p = sharedParts(materials);
    const g = new THREE.Group();
    const L = 4.6, W = 1.85, clear = .32;

    const paint = materials.standard(`car-paint-${color}`, { color, roughness: .28, metalness: .55 });

    // lower body
    part(g, p.box, paint, [L, .62, W], [0, clear + .31, 0]);
    // hood/boot slope suggestion + cabin
    part(g, p.box, paint, [2.5, .58, W - .12], [-.15, clear + .88, 0]);
    part(g, p.box, p.glass, [2.3, .5, W - .08], [-.15, clear + .9, 0], false);
    // windscreen & rear screen (angled boxes)
    const ws = part(g, p.box, p.glass, [.08, .72, W - .2], [1.12, clear + .88, 0], false);
    ws.rotation.z = -.62;
    const rs = part(g, p.box, p.glass, [.08, .66, W - .2], [-1.42, clear + .88, 0], false);
    rs.rotation.z = .7;
    part(g, p.box, p.chassis, [L - .2, .18, W - .1], [0, clear + .02, 0], false);

    const w = wheels(g, p, [[1.45, W / 2 - .12], [1.45, -W / 2 + .12], [-1.45, W / 2 - .12], [-1.45, -W / 2 + .12]], .34, .24);
    lights(g, p, { length: L, width: W, headY: clear + .42, tailY: clear + .45, headH: .16, tailH: .18 });
    return { group: g, wheels: w, wheelRadius: .34, length: L, height: 1.6 + clear };
}

export const VEHICLE_BUILDERS = { bus: buildBus, truck: buildTruck, car: buildCar };
