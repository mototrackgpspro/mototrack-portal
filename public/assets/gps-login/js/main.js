/**
 * Entry point of the login-page 3D scene.
 * Loaded as <script type="module">; three.js is resolved through the import map
 * in the Blade view (local vendor copy if present, CDN otherwise).
 */
function hasWebGL() {
    try {
        const c = document.createElement('canvas');
        return !!(window.WebGLRenderingContext && (c.getContext('webgl2') || c.getContext('webgl')));
    } catch (e) {
        return false;
    }
}

function fallback(sceneEl, reason) {
    document.body.classList.add('gps-no-webgl');
    sceneEl?.classList.add('is-ready');
    if (reason) console.warn('[gps-login] 3D scene disabled:', reason);
}

async function boot() {
    const sceneEl = document.getElementById('gpsScene');
    const mount = document.getElementById('gpsSceneMount');
    if (!sceneEl || !mount) return;

    const config = window.GPS_LOGIN || {};
    const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

    if (config.enabled === false || !hasWebGL()) return fallback(sceneEl, 'WebGL not available');

    try {
        const { GPSScene } = await import('./core/GPSScene.js');
        const scene = new GPSScene(mount, { ...config, quality: reduceMotion ? 'low' : config.quality });
        await scene.init();
        sceneEl.classList.add('is-ready');
        window.addEventListener('pagehide', () => scene.dispose(), { once: true });
        window.__gpsLoginScene = scene;
    } catch (e) {
        fallback(sceneEl, e);
    }
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
else boot();
