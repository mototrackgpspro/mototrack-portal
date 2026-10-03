import * as THREE from 'three';
import { MaterialLibrary } from './MaterialLibrary.js';
import { Sky } from '../environment/Sky.js';
import { WaterAnimation } from '../environment/WaterAnimation.js';
import { PadmaBridge } from '../environment/PadmaBridge.js';
import { Terrain } from '../environment/Terrain.js';
import { Monument } from '../environment/Monument.js';
import { FlagAnimation } from '../environment/FlagAnimation.js';
import { Birds } from '../environment/Birds.js';
import { VEHICLE_BUILDERS, disposeSharedVehicleParts } from '../vehicles/vehicleModels.js';
import { Vehicle } from '../vehicles/Vehicle.js';
import { ModelLoader } from '../assets/ModelLoader.js';
import { VehicleTracker } from '../tracking/VehicleTracker.js';
import { createProvider } from '../tracking/GPSDataProviders.js';
import { TrackingMarkers } from '../tracking/TrackingMarkers.js';

/** Lane layout on the bridge deck (PadmaBridge.METRICS.lanes = [-11.2, -4.1, 4.1, 11.2]).
 *  The train runs on the lower (railway) deck inside the truss. */
const LANE_BY_TYPE = {
    truck: { laneZ: 11.2, direction: 1,  startX: -60 },
    bus:   { laneZ: 4.1,  direction: 1,  startX: 60 },
    car:   { laneZ: -4.1, direction: -1, startX: 20 },
    train: { laneZ: PadmaBridge.METRICS.tracks[1], direction: -1, startX: 260, rail: true },
};
const VEHICLE_LENGTH = { bus: 12, truck: 10, car: 4.6, train: 218 };
/** vehicles are drawn larger than life so they read clearly at this camera distance */
const VEHICLE_SCALE = 1.8;
const SCALE_BY_TYPE = { train: 1.5 };   // max that still fits under the road deck

/**
 * The whole login-page 3D scene: Padma Bridge over the river, the national
 * monument, the flag and three GPS-tracked vehicles.
 *
 *   const scene = new GPSScene(containerElement, window.GPS_LOGIN);
 *   await scene.init();
 *   scene.dispose();
 */
export class GPSScene {
    constructor(container, config = {}) {
        this.container = container;
        this.config = config;
        this.quality = config.quality || GPSScene.detectQuality();
        this.clock = new THREE.Clock(false);
        this.elapsed = 0;
        this.running = false;
        this.vehicles = [];
        this.frame = null;
        this.size = { w: 1, h: 1 };
        this.onVisibility = this.onVisibility.bind(this);
        this.loop = this.loop.bind(this);
    }

    static detectQuality() {
        const cores = navigator.hardwareConcurrency || 4;
        const mem = navigator.deviceMemory || 4;
        const small = Math.min(window.innerWidth, window.innerHeight) < 700;
        if (small || cores <= 4 || mem <= 2) return 'low';
        return 'high';
    }

    async init() {
        const low = this.quality === 'low';

        // --- renderer ---------------------------------------------------
        this.renderer = new THREE.WebGLRenderer({ antialias: !low, alpha: false, powerPreference: 'high-performance' });
        this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, low ? 1.25 : 1.75));
        this.renderer.outputColorSpace = THREE.SRGBColorSpace;
        this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
        this.renderer.toneMappingExposure = 1.05;
        this.renderer.shadowMap.enabled = !low;
        this.renderer.shadowMap.type = THREE.PCFSoftShadowMap;
        this.renderer.domElement.className = 'gps-scene__canvas';
        this.container.appendChild(this.renderer.domElement);

        // --- scene, fog, camera -----------------------------------------
        this.scene = new THREE.Scene();
        const haze = '#bcd9f0';
        this.scene.fog = new THREE.Fog(haze, 380, 1500);
        this.scene.background = new THREE.Color(haze);

        this.camera = new THREE.PerspectiveCamera(50, 1, 1, 6000);
        this.camBase = new THREE.Vector3(-40, 90, 250);   // a little higher so the road deck is visible
        this.target = new THREE.Vector3(10, 12, 0);
        this.lookTarget = this.target.clone();

        // --- lighting ---------------------------------------------------
        this.sunDir = new THREE.Vector3(-.4, .8, .45).normalize();
        const hemi = new THREE.HemisphereLight('#dcecff', '#4f6b3a', .75);
        const sun = new THREE.DirectionalLight('#fff1dc', 2.4);
        sun.position.copy(this.sunDir).multiplyScalar(420);
        sun.target.position.set(-20, 0, 40);
        if (!low) {
            sun.castShadow = true;
            sun.shadow.mapSize.set(2048, 2048);
            const c = sun.shadow.camera;
            c.left = -260; c.right = 260; c.top = 200; c.bottom = -200;
            c.near = 50; c.far = 1000;
            sun.shadow.bias = -.0004;
            sun.shadow.normalBias = .6;
        }
        this.scene.add(hemi, sun, sun.target);
        this.sun = sun;

        // --- world ------------------------------------------------------
        this.materials = new MaterialLibrary();
        this.sky = new Sky(this.scene, this.sunDir, { horizon: haze, quality: this.quality });
        this.water = new WaterAnimation(this.scene, {
            sunDirection: this.sunDir,
            fog: this.scene.fog,
            segments: low ? [160, 105] : [280, 184],
            quality: this.quality,
        });
        this.bridge = new PadmaBridge(this.scene, this.materials, { quality: this.quality });

        const groundY = Terrain.GROUND_Y;
        const monumentPos = new THREE.Vector3(-65, 0, 100);   // Monument adds groundY itself
        const flagPos = new THREE.Vector3(-35, groundY, 120);
        this.terrain = new Terrain(this.scene, this.materials, {
            quality: this.quality,
            keepClear: [
                { x: monumentPos.x, z: monumentPos.z, r: 52 },
                { x: flagPos.x, z: flagPos.z, r: 8 },
            ],
        });
        // front of the monument (local +Z) faces the camera
        const toCam = Math.atan2(this.camBase.x - monumentPos.x, this.camBase.z - monumentPos.z);
        this.monument = new Monument(this.scene, this.materials, {
            position: monumentPos, rotationY: toCam, groundY, quality: this.quality,
        });
        this.flag = new FlagAnimation(this.scene, this.materials, { position: flagPos, quality: this.quality });
        this.birds = new Birds(this.scene, { quality: this.quality });

        // optional GLB models (the Blade view only lists files that exist)
        this.models = new ModelLoader(this.config.models || {});
        await this.#replaceWithModels();

        // --- vehicles + tracking ----------------------------------------
        const vehicleData = this.config.vehicles || [];
        const provider = createProvider(this.config.tracking || {}, vehicleData);
        this.tracker = new VehicleTracker(vehicleData, provider);
        await this.#createVehicles(vehicleData);
        this.markers = new TrackingMarkers(this.container);

        // --- lifecycle --------------------------------------------------
        this.resizeObserver = new ResizeObserver(() => this.resize());
        this.resizeObserver.observe(this.container);
        document.addEventListener('visibilitychange', this.onVisibility);
        this.resize();

        this.tracker.start();
        this.start();
        return this;
    }

    /** GLB bridge/monument replace the procedural versions when supplied. */
    async #replaceWithModels() {
        if (this.models.has('bridge')) {
            const m = await this.models.load('bridge', { targetLength: PadmaBridge.METRICS.length });
            if (m) {
                this.bridge.dispose();
                this.scene.add(m);
                this.bridge = { group: m, dispose: () => m.removeFromParent() };
            }
        }
        if (this.models.has('monument')) {
            const m = await this.models.load('monument', { targetLength: 70 });
            if (m) {
                m.position.copy(this.monument.group.position);
                m.rotation.y = this.monument.group.rotation.y;
                this.monument.dispose();
                this.scene.add(m);
                this.monument = { group: m, dispose: () => m.removeFromParent() };
            }
        }
    }

    async #createVehicles(list) {
        const roadY = PadmaBridge.METRICS.roadY;
        const castShadow = this.quality !== 'low';

        for (const data of list) {
            const type = VEHICLE_BUILDERS[data.type] ? data.type : 'car';
            const lane = LANE_BY_TYPE[type];
            const scale = SCALE_BY_TYPE[type] || VEHICLE_SCALE;
            const isRail = !!lane.rail;

            // procedural model always provides wheels/lights metadata; a GLB replaces its body
            let model = VEHICLE_BUILDERS[type](this.materials, data.color);
            const glb = await this.models.load(type, { targetLength: VEHICLE_LENGTH[type] * scale, castShadow });
            if (glb) {
                const box = new THREE.Box3().setFromObject(glb);
                model = { group: glb, wheels: [], wheelRadius: 1, length: VEHICLE_LENGTH[type] * scale, height: box.max.y };
            } else {
                model.group.traverse(o => { if (o.isMesh) { o.castShadow = castShadow; o.receiveShadow = true; } });
                model.group.scale.setScalar(scale);
                model.wheelRadius *= scale;
                model.height *= scale;
                model.length *= scale;
            }
            this.scene.add(model.group);

            this.vehicles.push(new Vehicle({
                id: String(data.id),
                type,
                model,
                laneZ: data.laneZ ?? lane.laneZ,
                direction: data.direction ?? lane.direction,
                startX: data.startX ?? lane.startX,
                roadY: isRail ? PadmaBridge.METRICS.railY : roadY,
                // loop points sit just outside the visible part of the bridge
                // (the long train needs extra room so its last coach is off-screen too)
                wrapMin: isRail ? -270 - model.length : -270,
                wrapMax: isRail ? 540 + model.length : 540,
            }));
        }
    }

    resize() {
        const w = Math.max(1, this.container.clientWidth);
        const h = Math.max(1, this.container.clientHeight);
        this.size = { w, h };
        // Desktop: the scene fills the whole page but the login panel covers the
        // right 40%, so the view is framed for the visible left 60% (off-centre projection).
        const overlay = !window.matchMedia('(max-width: 860px), (max-aspect-ratio: 4/5)').matches;
        const panel = overlay ? document.querySelector('.gps-panel') : null;
        const focusW = panel ? Math.max(w * .4, w - panel.getBoundingClientRect().width) : w;
        const aspect = focusW / h;
        this.camera.aspect = aspect;
        if (focusW < w) this.camera.setViewOffset(focusW, h, 0, 0, w, h);
        else this.camera.clearViewOffset();
        // keep a constant horizontal field of view (~54°) so the bridge fills
        // wide screens and the landmarks stay in frame on narrow ones
        const halfH = THREE.MathUtils.degToRad(27);
        const vfov = THREE.MathUtils.radToDeg(2 * Math.atan(Math.tan(halfH) / aspect));
        this.camera.fov = THREE.MathUtils.clamp(vfov, 34, 62);
        // on portrait screens swing the view toward the monument
        const portrait = overlay ? 0 : THREE.MathUtils.clamp((1 - aspect) / .55, 0, 1);
        this.lookTarget.set(this.target.x - 55 * portrait, this.target.y, this.target.z + 10 * portrait);
        this.camera.updateProjectionMatrix();
        this.renderer.setSize(w, h, false);
        if (!this.running) this.render(0);
    }

    onVisibility() {
        if (document.hidden) this.stop();
        else this.start();
    }

    start() {
        if (this.running) return;
        this.running = true;
        this.clock.start();
        this.tracker?.start();
        this.frame = requestAnimationFrame(this.loop);
    }

    stop() {
        this.running = false;
        this.clock.stop();
        this.tracker?.stop();
        if (this.frame) cancelAnimationFrame(this.frame);
        this.frame = null;
    }

    loop() {
        if (!this.running) return;
        this.frame = requestAnimationFrame(this.loop);
        // clamp delta: no jumps after a stall or when the tab comes back
        const delta = Math.min(this.clock.getDelta(), 1 / 20);
        this.render(delta);
    }

    render(delta) {
        this.elapsed += delta;
        const t = this.elapsed;

        // slow cinematic drift around the base position
        this.camera.position.set(
            this.camBase.x + Math.sin(t * .045) * 22,
            this.camBase.y + Math.sin(t * .07) * 4,
            this.camBase.z + Math.cos(t * .045) * 10,
        );
        this.camera.lookAt(
            this.lookTarget.x + Math.sin(t * .03) * 8,
            this.lookTarget.y,
            this.lookTarget.z,
        );

        this.sky.update(this.camera, t);
        this.water.update(delta, t);
        this.flag.update(delta, t);
        this.birds?.update(delta, t);
        for (const v of this.vehicles) v.update(delta, this.tracker.get(v.id));

        this.renderer.render(this.scene, this.camera);
        this.markers.update(this.camera, this.vehicles, this.tracker, this.size.w, this.size.h);
    }

    dispose() {
        this.stop();
        document.removeEventListener('visibilitychange', this.onVisibility);
        this.resizeObserver?.disconnect();
        this.tracker?.dispose();
        this.markers?.dispose();
        this.vehicles.forEach(v => v.dispose());
        disposeSharedVehicleParts();
        [this.sky, this.water, this.bridge, this.terrain, this.monument, this.flag, this.birds].forEach(o => o?.dispose());
        this.models?.dispose();
        this.materials?.dispose();
        this.renderer?.dispose();
        this.renderer?.domElement.remove();
    }
}
