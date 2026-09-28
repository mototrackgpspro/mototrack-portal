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

    /** Asphalt with lane markings, tiled along the bridge. */
    roadTexture(anisotropy = 4) {
        return this.texture('road', () => {
            const c = document.createElement('canvas');
            c.width = 512; c.height = 256;
            const g = c.getContext('2d');

            g.fillStyle = '#3b3f45';
            g.fillRect(0, 0, 512, 256);
            // asphalt grain
            const img = g.getImageData(0, 0, 512, 256);
            for (let i = 0; i < img.data.length; i += 4) {
                const n = (Math.random() - .5) * 22;
                img.data[i] += n; img.data[i + 1] += n; img.data[i + 2] += n;
            }
            g.putImageData(img, 0, 0);

            // edge lines
            g.fillStyle = '#e8e6d9';
            g.fillRect(0, 10, 512, 4);
            g.fillRect(0, 242, 512, 4);
            // median (double yellow)
            g.fillStyle = '#d9b43a';
            g.fillRect(0, 124, 512, 3);
            g.fillRect(0, 130, 512, 3);
            // dashed lane lines
            g.fillStyle = '#e8e6d9';
            for (let x = 0; x < 512; x += 128) {
                g.fillRect(x, 67, 70, 3);
                g.fillRect(x, 187, 70, 3);
            }

            const t = new THREE.CanvasTexture(c);
            t.wrapS = THREE.RepeatWrapping;
            t.wrapT = THREE.ClampToEdgeWrapping;
            t.colorSpace = THREE.SRGBColorSpace;
            t.anisotropy = anisotropy;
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
