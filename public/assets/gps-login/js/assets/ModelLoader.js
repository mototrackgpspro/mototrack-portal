import * as THREE from 'three';

/**
 * Optional GLB/GLTF support.
 *
 * Drop models into public/assets/3d/ (bus.glb, truck.glb, car.glb, padma-bridge.glb, monument.glb).
 * The Blade view only passes URLs of files that actually exist, so a missing model
 * never causes a 404 — the procedural fallback is used instead.
 */
export class ModelLoader {
    constructor(urls = {}) {
        this.urls = urls;
        this.loader = null;
        this.cache = new Map();
    }

    has(key) {
        return !!this.urls[key];
    }

    async #gltfLoader() {
        if (!this.loader) {
            const { GLTFLoader } = await import('three/addons/loaders/GLTFLoader.js');
            this.loader = new GLTFLoader();
        }
        return this.loader;
    }

    /**
     * Loads a model and normalises it: centred on X/Z, resting on y = 0,
     * optionally scaled to `targetLength` along its longest horizontal side
     * and rotated so it faces +X.
     * Resolves to null on any failure (caller falls back to procedural geometry).
     */
    async load(key, { targetLength = null, rotationY = 0, castShadow = true } = {}) {
        if (!this.has(key)) return null;
        try {
            if (!this.cache.has(key)) {
                const loader = await this.#gltfLoader();
                this.cache.set(key, loader.loadAsync(this.urls[key]));
            }
            const gltf = await this.cache.get(key);
            const root = gltf.scene.clone(true);
            root.rotation.y = rotationY;
            root.updateMatrixWorld(true);

            const box = new THREE.Box3().setFromObject(root);
            const size = box.getSize(new THREE.Vector3());
            if (targetLength) {
                const s = targetLength / Math.max(size.x, size.z);
                root.scale.multiplyScalar(s);
                root.updateMatrixWorld(true);
                box.setFromObject(root);
            }
            const centre = box.getCenter(new THREE.Vector3());
            root.position.x -= centre.x;
            root.position.z -= centre.z;
            root.position.y -= box.min.y;

            root.traverse(o => {
                if (o.isMesh) { o.castShadow = castShadow; o.receiveShadow = true; }
            });
            const wrapper = new THREE.Group();
            wrapper.add(root);
            return wrapper;
        } catch (e) {
            console.warn(`[gps-login] model "${key}" could not be loaded, using fallback`, e);
            return null;
        }
    }

    dispose() {
        this.cache.clear();
    }
}
