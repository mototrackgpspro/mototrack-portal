import * as THREE from 'three';

/**
 * One shared set of materials / textures for the whole scene.
 * Everything is created once, reused by every mesh and disposed together.
 */
export class MaterialLibrary {
    constructor() {
        this.materials = new Map();
        this.textures = new Map();
    }

    /** Returns a cached material, creating it with `factory` the first time. */
    get(key, factory) {
        if (!this.materials.has(key)) this.materials.set(key, factory());
        return this.materials.get(key);
    }

    texture(key, factory) {
        if (!this.textures.has(key)) this.textures.set(key, factory());
        return this.textures.get(key);
    }

    standard(key, params) {
        return this.get(key, () => new THREE.MeshStandardMaterial(params));
    }

    /* ------------------------------------------------------------------ */
    /* Procedural canvas textures (no image downloads needed)              */
    /* ------------------------------------------------------------------ */

    /**
     * Asphalt with lane markings, tiled along the bridge.
     * Canvas height = full carriageway width (31 m): shoulders, 2 lanes each way,
     * dashed lane lines, solid edge lines and a double yellow centre line.
     */
    roadTexture(anisotropy = 8) {
        return this.texture('road', () => {
            const W = 1024, H = 512;
            const c = document.createElement('canvas');
            c.width = W; c.height = H;
            const g = c.getContext('2d');
            const zToY = z => (z + 15.5) / 31 * H;      // metres across the road -> pixels

            g.fillStyle = '#4b4f55';
            g.fillRect(0, 0, W, H);
            // asphalt grain + a few darker patches / tyre tracks
            const img = g.getImageData(0, 0, W, H);
            for (let i = 0; i < img.data.length; i += 4) {
                const n = (Math.random() - .5) * 26;
                img.data[i] += n; img.data[i + 1] += n; img.data[i + 2] += n;
            }
            g.putImageData(img, 0, 0);
            g.fillStyle = 'rgba(20,22,26,.16)';
            for (const z of [-12.2, -10.2, -5.1, -3.1, 3.1, 5.1, 10.2, 12.2]) g.fillRect(0, zToY(z) - 5, W, 10);
            // lighter shoulders
            g.fillStyle = 'rgba(255,255,255,.07)';
            g.fillRect(0, 0, W, zToY(-14.6));
            g.fillRect(0, zToY(14.6), W, H - zToY(14.6));

            // solid white edge lines
            g.fillStyle = '#f2f0e6';
            for (const z of [-14.6, 14.6]) g.fillRect(0, zToY(z) - 4, W, 8);
            // double yellow centre line
            g.fillStyle = '#e4b930';
            for (const z of [-.55, .55]) g.fillRect(0, zToY(z) - 3, W, 6);
            // dashed lane lines
            g.fillStyle = '#f2f0e6';
            for (let x = 0; x < W; x += 256) {
                for (const z of [-7.65, 7.65]) g.fillRect(x, zToY(z) - 3, 150, 6);
            }

            const t = new THREE.CanvasTexture(c);
            t.wrapS = THREE.RepeatWrapping;
            t.wrapT = THREE.ClampToEdgeWrapping;
            t.colorSpace = THREE.SRGBColorSpace;
            t.anisotropy = anisotropy;
            return t;
        });
    }

    /** Fair-faced concrete with faint vertical formwork lines (monument walls). */
    concreteTexture() {
        return this.texture('concrete-formwork', () => {
            const c = document.createElement('canvas');
            c.width = 256; c.height = 256;
            const g = c.getContext('2d');
            g.fillStyle = '#d9d3c7';
            g.fillRect(0, 0, 256, 256);
            const img = g.getImageData(0, 0, 256, 256);
            for (let i = 0; i < img.data.length; i += 4) {
                const n = (Math.random() - .5) * 14;
                img.data[i] += n; img.data[i + 1] += n; img.data[i + 2] += n;
            }
            g.putImageData(img, 0, 0);
            for (let x = 0; x < 256; x += 32) {
                g.fillStyle = 'rgba(90,80,65,.16)';
                g.fillRect(x, 0, 2, 256);
                g.fillStyle = 'rgba(255,255,255,.12)';
                g.fillRect(x + 2, 0, 1, 256);
            }
            for (let y = 0; y < 256; y += 64) {
                g.fillStyle = 'rgba(90,80,65,.08)';
                g.fillRect(0, y, 256, 1);
            }
            const t = new THREE.CanvasTexture(c);
            t.wrapS = t.wrapT = THREE.RepeatWrapping;
            t.colorSpace = THREE.SRGBColorSpace;
            return t;
        });
    }

    /** Grass with soft colour variation, tiled over the land. */
    grassTexture(anisotropy = 4) {
        return this.texture('grass', () => {
            const c = document.createElement('canvas');
            c.width = c.height = 256;
            const g = c.getContext('2d');
            g.fillStyle = '#4f8f3c';
            g.fillRect(0, 0, 256, 256);
            for (let i = 0; i < 2600; i++) {
                const x = Math.random() * 256, y = Math.random() * 256;
                const l = 30 + Math.random() * 22;
                g.fillStyle = `hsl(${95 + Math.random() * 25}, ${38 + Math.random() * 18}%, ${l}%)`;
                g.fillRect(x, y, 2, 2 + Math.random() * 3);
            }
            const t = new THREE.CanvasTexture(c);
            t.wrapS = t.wrapT = THREE.RepeatWrapping;
            t.colorSpace = THREE.SRGBColorSpace;
            t.anisotropy = anisotropy;
            return t;
        });
    }

    /** Bangladesh flag: bottle green field, red disc slightly toward the hoist. */
    flagTexture() {
        return this.texture('flag', () => {
            const w = 500, h = 300;
            const c = document.createElement('canvas');
            c.width = w; c.height = h;
            const g = c.getContext('2d');
            g.fillStyle = '#006a4e';
            g.fillRect(0, 0, w, h);
            g.fillStyle = '#f42a41';
            g.beginPath();
            g.arc(w * 9 / 20, h / 2, w / 5, 0, Math.PI * 2);
            g.fill();
            const t = new THREE.CanvasTexture(c);
            t.colorSpace = THREE.SRGBColorSpace;
            return t;
        });
    }

    dispose() {
        this.materials.forEach(m => m.dispose());
        this.textures.forEach(t => t.dispose());
        this.materials.clear();
        this.textures.clear();
    }
}
