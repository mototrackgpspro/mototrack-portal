import * as THREE from 'three';

/**
 * Daytime sky dome: deep-blue zenith fading to a hazy horizon, sun glow and
 * slowly drifting procedural cumulus clouds. One draw call, no textures.
 */
export class Sky {
    constructor(scene, sunDirection, { horizon = '#bcd9f0', quality = 'high' } = {}) {
        this.geometry = new THREE.SphereGeometry(4000, 48, 24);
        this.material = new THREE.ShaderMaterial({
            side: THREE.BackSide,
            depthWrite: false,
            fog: false,
            defines: { OCTAVES: quality === 'low' ? 4 : 6 },
            uniforms: {
                uTime:     { value: 0 },
                uZenith:   { value: new THREE.Color('#1c64c4') },
                uMid:      { value: new THREE.Color('#4f95e0') },
                uHorizon:  { value: new THREE.Color(horizon) },
                uGround:   { value: new THREE.Color(horizon) },   // open water to the horizon: no visible seam
                uSunDir:   { value: sunDirection.clone().normalize() },
                uSunColor: { value: new THREE.Color('#fff4d6') },
                uCover:    { value: .48 },            // 0 = clear sky, 1 = overcast
            },
            vertexShader: /* glsl */`
                varying vec3 vDir;
                void main() {
                    vDir = normalize(position);
                    vec4 p = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
                    gl_Position = p.xyww;            // always at the far plane
                }`,
            fragmentShader: /* glsl */`
                uniform vec3 uZenith, uMid, uHorizon, uGround, uSunDir, uSunColor;
                uniform float uTime, uCover;
                varying vec3 vDir;

                float hash(vec2 p) { return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453); }
                float noise(vec2 p) {
                    vec2 i = floor(p), f = fract(p);
                    vec2 u = f * f * (3.0 - 2.0 * f);
                    return mix(mix(hash(i), hash(i + vec2(1, 0)), u.x),
                               mix(hash(i + vec2(0, 1)), hash(i + vec2(1, 1)), u.x), u.y);
                }
                float fbm(vec2 p) {
                    float v = 0.0, a = 0.5;
                    mat2 r = mat2(0.8, -0.6, 0.6, 0.8);
                    for (int i = 0; i < OCTAVES; i++) { v += a * noise(p); p = r * p * 2.03 + 11.7; a *= 0.5; }
                    return v;
                }

                void main() {
                    vec3 d = normalize(vDir);
                    float h = d.y;

                    // Rayleigh-like gradient: deep blue overhead, pale hazy horizon
                    vec3 col;
                    if (h > 0.0) {
                        col = mix(uHorizon, uMid, smoothstep(0.0, 0.07, h));
                        col = mix(col, uZenith, smoothstep(0.05, 0.42, h));
                    } else {
                        col = mix(uHorizon, uGround, smoothstep(0.0, -0.08, h));
                    }

                    float sun = max(dot(d, uSunDir), 0.0);
                    col += uSunColor * (pow(sun, 8.0) * 0.12 + pow(sun, 64.0) * 0.25);

                    // clouds: project the view ray onto a flat cloud layer
                    if (h > 0.0) {
                        vec2 uv = d.xz / (h + 0.08) * 1.6;
                        uv += vec2(uTime * 0.010, uTime * 0.004);
                        float n = fbm(uv);
                        float detail = fbm(uv * 3.1 + 5.0);
                        float cover = smoothstep(1.0 - uCover, 1.0 - uCover + 0.32, n * 0.85 + detail * 0.25);
                        // lit tops, soft grey undersides
                        float shade = smoothstep(0.35, 0.9, fbm(uv + uSunDir.xz * 0.12));
                        vec3 cloud = mix(vec3(0.72, 0.77, 0.84), vec3(1.0, 0.99, 0.97), 1.0 - shade * 0.6);
                        cloud += uSunColor * pow(sun, 6.0) * 0.25;
                        // fade clouds into the haze near the horizon
                        float fade = smoothstep(0.008, 0.07, h);
                        col = mix(col, cloud, cover * fade * 0.92);
                    }

                    col += uSunColor * pow(sun, 900.0) * 1.2;   // sun disc
                    gl_FragColor = vec4(col, 1.0);
                    #include <colorspace_fragment>
                }`,
        });
        this.mesh = new THREE.Mesh(this.geometry, this.material);
        this.mesh.frustumCulled = false;
        this.mesh.renderOrder = -1;
        scene.add(this.mesh);
    }

    /** keeps the dome centred on the camera so it never gets clipped; drifts the clouds */
    update(camera, elapsed = 0) {
        this.mesh.position.copy(camera.position);
        this.material.uniforms.uTime.value = elapsed;
    }

    dispose() {
        this.mesh.removeFromParent();
        this.geometry.dispose();
        this.material.dispose();
    }
}
