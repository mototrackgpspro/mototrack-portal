import * as THREE from 'three';

/**
 * Animated river surface, running all the way to the horizon.
 * - large swells move the vertices (GPU, no per-frame CPU work)
 * - many smaller wind waves and ripples are added per pixel as normal detail,
 *   so the surface looks choppy at any distance without a huge mesh
 * - fresnel mix between water colour and sky reflection, sun glitter, soft wave-crest highlights
 */
export class WaterAnimation {
    /**
     * @param {THREE.Scene} scene
     * @param {object} opts { size, segments, center, sunDirection, fog, quality }
     */
    constructor(scene, {
        size = [7000, 4600],
        segments = [280, 184],
        center = [0, -1100],
        sunDirection,
        fog,
        quality = 'high',
    } = {}) {
        this.geometry = new THREE.PlaneGeometry(size[0], size[1], segments[0], segments[1]);
        this.geometry.rotateX(-Math.PI / 2);

        this.material = new THREE.ShaderMaterial({
            transparent: true,
            defines: { DETAIL_WAVES: quality === 'low' ? 5 : 8 },
            uniforms: {
                uTime:      { value: 0 },
                uDeep:      { value: new THREE.Color('#174a5c') },
                uShallow:   { value: new THREE.Color('#3a8290') },
                uSky:       { value: new THREE.Color('#7fb2e2') },
                uSunDir:    { value: sunDirection.clone().normalize() },
                uSunColor:  { value: new THREE.Color('#fff1cf') },
                uFogColor:  { value: fog ? fog.color.clone() : new THREE.Color('#bcd9f0') },
                uFogNear:   { value: fog ? fog.near : 400 },
                uFogFar:    { value: fog ? fog.far : 1600 },
                uOpacity:   { value: 0.95 },
                uChop:      { value: 1.0 },           // overall wave strength
            },
            vertexShader: /* glsl */`
                uniform float uTime;
                varying vec3 vWorld;
                varying vec3 vSwellNormal;
                varying float vViewDepth;
                varying float vCrest;

                // directional wave: height + analytic derivative (dh/dx, dh/dz)
                vec3 wave(vec2 p, vec2 dir, float amp, float len, float speed) {
                    float k = 6.28318 / len;
                    float f = k * dot(dir, p) - speed * k * uTime;
                    return vec3(amp * sin(f), amp * k * cos(f) * dir);
                }

                void main() {
                    vec4 world = modelMatrix * vec4(position, 1.0);
                    vec2 p = world.xz;
                    // long swells only — the mesh is sized for these wavelengths
                    vec3 w = vec3(0.0);
                    w += wave(p, normalize(vec2( 1.0,  0.35)), 1.10, 150.0, 4.2);
                    w += wave(p, normalize(vec2( 0.3,  1.0 )), 0.75, 105.0, 3.6);
                    w += wave(p, normalize(vec2(-0.6,  0.8 )), 0.45,  88.0, 3.1);
                    world.y += w.x;
                    vSwellNormal = normalize(vec3(-w.y, 1.0, -w.z));
                    vCrest = w.x;

                    vWorld = world.xyz;
                    vec4 mv = viewMatrix * world;
                    vViewDepth = -mv.z;
                    gl_Position = projectionMatrix * mv;
                }`,
            fragmentShader: /* glsl */`
                uniform vec3 uDeep, uShallow, uSky, uSunDir, uSunColor, uFogColor;
                uniform float uFogNear, uFogFar, uOpacity, uTime, uChop;
                varying vec3 vWorld;
                varying vec3 vSwellNormal;
                varying float vViewDepth;
                varying float vCrest;

                // slope of one wind wave (dh/dx, dh/dz)
                vec2 slope(vec2 p, vec2 dir, float amp, float len, float speed) {
                    float k = 6.28318 / len;
                    float f = k * dot(dir, p) - speed * k * uTime;
                    return amp * k * cos(f) * dir;
                }

                void main() {
                    vec2 p = vWorld.xz;
                    // detail fades with distance so far water doesn't shimmer
                    float near = exp(-vViewDepth / 520.0);
                    float mid  = exp(-vViewDepth / 1400.0);

                    vec2 s = vec2(0.0);
                    s += slope(p, normalize(vec2( 1.0,  0.2)), 0.55, 34.0, 2.9) * mid;
                    s += slope(p, normalize(vec2( 0.5,  1.0)), 0.40, 22.0, 2.4) * mid;
                    s += slope(p, normalize(vec2(-0.8,  0.6)), 0.30, 15.0, 2.0) * mid;
                    s += slope(p, normalize(vec2( 0.9, -0.5)), 0.20,  9.5, 1.7) * near;
                    s += slope(p, normalize(vec2(-0.3,  1.0)), 0.14,  6.3, 1.4) * near;
                    #if DETAIL_WAVES > 5
                    s += slope(p, normalize(vec2( 0.7,  0.7)), 0.09,  4.1, 1.2) * near;
                    s += slope(p, normalize(vec2(-1.0, -0.2)), 0.06,  2.7, 1.0) * near;
                    s += slope(p, normalize(vec2( 0.2, -1.0)), 0.04,  1.9, 0.9) * near;
                    #endif
                    s *= uChop;

                    vec3 N = normalize(vSwellNormal + vec3(-s.x, 0.0, -s.y));
                    vec3 V = normalize(cameraPosition - vWorld);
                    float fres = pow(1.0 - max(dot(N, V), 0.0), 4.0);

                    // large-scale colour variation (silt-laden Padma water)
                    float tint = 0.5 + 0.5 * sin(vWorld.x * 0.004 + vWorld.z * 0.006 + uTime * 0.05);
                    vec3 base = mix(uDeep, uShallow, 0.3 + 0.3 * tint);
                    // wave faces turned toward the viewer look deeper, crests catch the light
                    base *= 0.85 + 0.3 * clamp(dot(N, V), 0.0, 1.0);
                    vec3 col = mix(base, uSky, clamp(fres * 0.9 + 0.1, 0.0, 1.0));

                    // soft highlights on swell crests
                    col += vec3(0.9, 0.95, 1.0) * smoothstep(0.9, 1.9, vCrest) * 0.08 * near;

                    // sun glitter: sharp sparkle + broad sheen
                    vec3 H = normalize(uSunDir + V);
                    float nh = max(dot(N, H), 0.0);
                    col += uSunColor * (pow(nh, 400.0) * 2.2 + pow(nh, 40.0) * 0.12);

                    // aerial perspective
                    float fogF = smoothstep(uFogNear, uFogFar, vViewDepth);
                    col = mix(col, uFogColor, fogF);

                    gl_FragColor = vec4(col, mix(uOpacity, 1.0, fogF));
                    #include <colorspace_fragment>
                }`,
        });

        this.mesh = new THREE.Mesh(this.geometry, this.material);
        this.mesh.position.set(center[0], 0, center[1]);
        this.mesh.renderOrder = 1;          // after opaque objects so the transparency blends over them
        scene.add(this.mesh);
    }

    update(delta, elapsed) {
        this.material.uniforms.uTime.value = elapsed;
    }

    dispose() {
        this.mesh.removeFromParent();
        this.geometry.dispose();
        this.material.dispose();
    }
}
