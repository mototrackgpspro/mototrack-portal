import * as THREE from 'three';

/**
 * Painted, photo-like tree sprites generated at runtime on a <canvas>
 * (no image downloads). Thousands of individually shaded leaf dabs,
 * light from the upper-left, darker self-shadowed undersides.
 *
 * Species: 'broadleaf' (mango / rain tree), 'tall' (mahogany / koroi), 'palm' (coconut).
 */

function rng(seed) {
    return () => {
        seed |= 0; seed = seed + 0x6D2B79F5 | 0;
        let t = Math.imul(seed ^ seed >>> 15, 1 | seed);
        t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t;
        return ((t ^ t >>> 14) >>> 0) / 4294967296;
    };
}

const hsl = (h, s, l, a = 1) => `hsla(${h},${s}%,${l}%,${a})`;

function drawTrunk(ctx, r, { baseX, baseY, topX, topY, w0, w1, branches }) {
    const bark = ctx.createLinearGradient(baseX - w0, 0, baseX + w0, 0);
    bark.addColorStop(0, '#6b5341');
    bark.addColorStop(.45, '#4a372a');
    bark.addColorStop(1, '#2a1f18');
    ctx.fillStyle = bark;
    ctx.beginPath();
    ctx.moveTo(baseX - w0, baseY);
    ctx.quadraticCurveTo(baseX - w0 * .6, (baseY + topY) / 2, topX - w1, topY);
    ctx.lineTo(topX + w1, topY);
    ctx.quadraticCurveTo(baseX + w0 * .6, (baseY + topY) / 2, baseX + w0, baseY);
    ctx.closePath();
    ctx.fill();

    ctx.strokeStyle = '#3d2d22';
    ctx.lineCap = 'round';
    for (let i = 0; i < branches; i++) {
        const t = .5 + r() * .35;
        const sx = baseX + (topX - baseX) * t, sy = baseY + (topY - baseY) * t;
        const dir = r() < .5 ? -1 : 1;
        ctx.lineWidth = w1 * (.5 + r() * .6);
        ctx.beginPath();
        ctx.moveTo(sx, sy);
        ctx.quadraticCurveTo(sx + dir * (15 + r() * 25), sy - 30 - r() * 25, sx + dir * (35 + r() * 45), sy - 70 - r() * 50);
        ctx.stroke();
    }
}

/** leafy crown made of clusters of small leaf dabs */
function drawCrown(ctx, r, { cx, cy, rx, ry, hue, clusters, leaves, dabSize }) {
    const pts = [];
    for (let i = 0; i < clusters; i++) {
        // points inside an ellipse, slightly flattened at the bottom
        let x, y;
        do { x = r() * 2 - 1; y = r() * 2 - 1; } while (x * x + y * y > 1);
        pts.push({ x: cx + x * rx * .8, y: cy + y * ry * .74, s: .6 + r() * .5 });
    }
    // back-to-front: dark under-layer, mid tones, then sunlit highlights
    const passes = [
        { light: 11, sat: 30, count: 1, size: 1.2, alpha: .95 },
        { light: 18, sat: 34, count: 1, size: 1.0, alpha: .95 },
        { light: 26, sat: 36, count: .8, size: .85, alpha: .9 },
        { light: 35, sat: 40, count: .45, size: .7, alpha: .85, sunlit: true },
    ];
    for (const pass of passes) {
        for (const p of pts) {
            const n = Math.round(leaves * pass.count * p.s);
            const cr = 38 * p.s * pass.size * (rx / 200);
            for (let k = 0; k < n; k++) {
                const a = r() * Math.PI * 2, d = Math.sqrt(r()) * cr;
                let x = p.x + Math.cos(a) * d, y = p.y + Math.sin(a) * d;
                // light comes from upper-left: shift highlights that way, darken lower-right
                const nx = (x - cx) / rx, ny = (y - cy) / ry;
                if (pass.sunlit && (nx + ny) > -.1 + r() * .3) continue;
                const shade = -(nx * .35 + ny * .6) * 12 - Math.max(0, 1 - Math.hypot(nx, ny)) * 3 + (r() - .5) * 7;
                ctx.fillStyle = hsl(hue + (r() - .5) * 18, pass.sat + (r() - .5) * 10, Math.max(8, pass.light + shade), pass.alpha);
                const s = dabSize * (.6 + r() * .8);
                ctx.beginPath();
                ctx.ellipse(x, y, s, s * (.45 + r() * .3), r() * Math.PI, 0, Math.PI * 2);
                ctx.fill();
            }
        }
    }
}

function drawPalm(ctx, r, W, H) {
    const baseX = W * .48, baseY = H, topX = W * .56, topY = H * .3;
    // slender, slightly curved ringed trunk
    ctx.lineCap = 'round';
    for (let i = 0; i <= 60; i++) {
        const t = i / 60;
        const x = baseX + (topX - baseX) * t + Math.sin(t * 2.4) * 16;
        const y = baseY + (topY - baseY) * t;
        const w = 13 - t * 5;
        ctx.strokeStyle = i % 2 ? '#7a6a55' : '#5e5040';
        ctx.lineWidth = 7;
        ctx.beginPath();
        ctx.moveTo(x - w, y);
        ctx.lineTo(x + w, y);
        ctx.stroke();
    }
    const cx = topX + Math.sin(2.4) * 16, cy = topY;
    // fronds
    const fronds = 16;
    for (let f = 0; f < fronds; f++) {
        const ang = (f / fronds) * Math.PI * 2 + r() * .3;
        const len = 150 + r() * 70;
        const droop = 60 + r() * 60;
        const ex = cx + Math.cos(ang) * len;
        const ey = cy + Math.sin(ang) * len * .45 + droop;
        const mx = cx + Math.cos(ang) * len * .5;
        const my = cy + Math.sin(ang) * len * .3 - 30;
        const light = 22 + (Math.cos(ang) < 0 ? 12 : 0) + (Math.sin(ang) < 0 ? 8 : 0);
        ctx.strokeStyle = hsl(80, 28, light - 8);
        ctx.lineWidth = 3;
        ctx.beginPath(); ctx.moveTo(cx, cy); ctx.quadraticCurveTo(mx, my, ex, ey); ctx.stroke();
        // leaflets along the rachis
        for (let i = 2; i < 34; i++) {
            const t = i / 34;
            const x = (1 - t) * (1 - t) * cx + 2 * (1 - t) * t * mx + t * t * ex;
            const y = (1 - t) * (1 - t) * cy + 2 * (1 - t) * t * my + t * t * ey;
            const tx = 2 * (1 - t) * (mx - cx) + 2 * t * (ex - mx);
            const ty = 2 * (1 - t) * (my - cy) + 2 * t * (ey - my);
            const tl = Math.hypot(tx, ty) || 1;
            const nx = -ty / tl, ny = tx / tl;
            const l = (1 - Math.abs(t - .45) * 1.4) * 34;
            for (const s of [-1, 1]) {
                ctx.strokeStyle = hsl(78 + r() * 20, 30 + r() * 12, light - 3 + (r() - .5) * 10);
                ctx.lineWidth = 2.2;
                ctx.beginPath();
                ctx.moveTo(x, y);
                ctx.lineTo(x + (nx * s + tx / tl * .5) * l, y + (ny * s + ty / tl * .5) * l + l * .5);
                ctx.stroke();
            }
        }
    }
    // coconuts
    for (let i = 0; i < 6; i++) {
        ctx.fillStyle = hsl(45, 40, 25 + r() * 10);
        ctx.beginPath();
        ctx.arc(cx + (r() - .5) * 26, cy + 8 + r() * 14, 7, 0, Math.PI * 2);
        ctx.fill();
    }
}

const SPECIES = {
    broadleaf: { size: [512, 512], aspect: 1 },
    tall:      { size: [384, 512], aspect: .75 },
    palm:      { size: [512, 512], aspect: 1 },
};

export function createTreeTexture(species, seed = 7) {
    const [W, H] = SPECIES[species].size;
    const canvas = document.createElement('canvas');
    canvas.width = W; canvas.height = H;
    const ctx = canvas.getContext('2d');
    const r = rng(seed);

    if (species === 'palm') {
        drawPalm(ctx, r, W, H);
    } else if (species === 'tall') {
        drawTrunk(ctx, r, { baseX: W / 2, baseY: H, topX: W / 2, topY: H * .3, w0: 15, w1: 7, branches: 5 });
        drawCrown(ctx, r, { cx: W / 2, cy: H * .36, rx: W * .38, ry: H * .33, hue: 88, clusters: 44, leaves: 80, dabSize: 4.6 });
    } else {
        drawTrunk(ctx, r, { baseX: W / 2, baseY: H, topX: W / 2 + 6, topY: H * .52, w0: 20, w1: 10, branches: 6 });
        drawCrown(ctx, r, { cx: W / 2, cy: H * .4, rx: W * .44, ry: H * .33, hue: 96, clusters: 56, leaves: 85, dabSize: 5 });
    }

    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    tex.anisotropy = 4;
    return tex;
}

export const TREE_SPECIES = SPECIES;

/** three crossed vertical quads, 1 unit tall, base at y = 0; normals point up for soft, even lighting */
export function createCrossedQuadGeometry(aspect = 1, planes = 3) {
    const positions = [], uvs = [], normals = [], indices = [];
    for (let i = 0; i < planes; i++) {
        const a = (i / planes) * Math.PI;
        const c = Math.cos(a) * aspect / 2, s = Math.sin(a) * aspect / 2;
        const base = positions.length / 3;
        positions.push(-c, 0, -s,  c, 0, s,  c, 1, s,  -c, 1, -s);
        uvs.push(0, 0, 1, 0, 1, 1, 0, 1);
        for (let k = 0; k < 4; k++) normals.push(0, 1, 0);
        indices.push(base, base + 1, base + 2, base, base + 2, base + 3);
    }
    const g = new THREE.BufferGeometry();
    g.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
    g.setAttribute('uv', new THREE.Float32BufferAttribute(uvs, 2));
    g.setAttribute('normal', new THREE.Float32BufferAttribute(normals, 3));
    g.setIndex(indices);
    return g;
}
