// Draws the living sky on a canvas: drifting clouds by day, stars by night.
const fragmentSource = `
precision highp float;
uniform vec2 size;
uniform float time;
uniform float night;
float hash(vec2 p) { return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453); }
float noise(vec2 p) {
    vec2 i = floor(p), f = fract(p);
    f = f * f * (3.0 - 2.0 * f);
    return mix(mix(hash(i), hash(i + vec2(1, 0)), f.x), mix(hash(i + vec2(0, 1)), hash(i + vec2(1, 1)), f.x), f.y);
}
float fbm(vec2 p) {
    float value = 0.0, strength = 0.5;
    for (int i = 0; i < 6; i++) { value += strength * noise(p); p = p * 2.03 + vec2(1.7, 9.2); strength *= 0.5; }
    return value;
}
void main() {
    vec2 uv = gl_FragCoord.xy / size;
    vec2 p = gl_FragCoord.xy / min(size.y, 900.0);
    vec2 drift = vec2(time * 0.012, 0.0);
    float warp = fbm(p * 1.6 + drift);
    float cloud = fbm(p * vec2(1.5, 2.6) + warp * 1.3 + drift * 1.6);
    vec3 day = mix(vec3(0.86, 0.93, 1.0), vec3(0.30, 0.57, 0.93), smoothstep(0.0, 1.0, uv.y));
    day = mix(day, vec3(1.0), smoothstep(0.44, 0.76, cloud) * 0.92);
    vec3 dusk = mix(vec3(0.10, 0.17, 0.37), vec3(0.015, 0.035, 0.11), smoothstep(0.1, 1.0, uv.y));
    dusk += vec3(0.10, 0.13, 0.26) * smoothstep(0.48, 0.85, cloud) * 0.75;
    float seed = hash(floor(gl_FragCoord.xy / 3.0));
    float star = step(0.9965, seed) * (0.55 + 0.45 * sin(time * 1.4 + seed * 900.0));
    dusk += vec3(star) * smoothstep(0.15, 0.6, uv.y) * (1.0 - smoothstep(0.5, 0.8, cloud));
    vec3 colour = mix(day, dusk, night) + (hash(gl_FragCoord.xy) - 0.5) / 255.0;
    gl_FragColor = vec4(colour, 1.0);
}`;

const vertexSource = 'attribute vec2 position; void main() { gl_Position = vec4(position, 0.0, 1.0); }';
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const root = document.documentElement;
const targetNight = () => (root.dataset.theme === 'dark' ? 1 : 0);

function createSky(canvas) {
    const gl = canvas.getContext('webgl', { antialias: false });

    if (!gl) {
        return null;
    }

    const program = gl.createProgram();

    for (const [type, source] of [[gl.VERTEX_SHADER, vertexSource], [gl.FRAGMENT_SHADER, fragmentSource]]) {
        const shader = gl.createShader(type);
        gl.shaderSource(shader, source);
        gl.compileShader(shader);
        gl.attachShader(program, shader);
    }

    gl.linkProgram(program);

    if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
        return null;
    }

    gl.useProgram(program);
    gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
    // One oversized triangle covers the whole canvas.
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
    const position = gl.getAttribLocation(program, 'position');
    gl.enableVertexAttribArray(position);
    gl.vertexAttribPointer(position, 2, gl.FLOAT, false, 0, 0);

    return {
        gl,
        size: gl.getUniformLocation(program, 'size'),
        time: gl.getUniformLocation(program, 'time'),
        night: gl.getUniformLocation(program, 'night'),
    };
}

/** Draws on one canvas until the returned function is called. */
export function startSky(canvas) {
    const sky = createSky(canvas);

    if (!sky) {
        return () => {};
    }

    let night = targetNight();

    function draw(now) {
        const box = canvas.getBoundingClientRect();

        if (!box.width || box.bottom < 0 || box.top > window.innerHeight) {
            return;
        }

        const width = Math.round(box.width);
        const height = Math.round(box.height);

        if (canvas.width !== width || canvas.height !== height) {
            canvas.width = width;
            canvas.height = height;
            sky.gl.viewport(0, 0, width, height);
        }

        sky.gl.uniform2f(sky.size, width, height);
        sky.gl.uniform1f(sky.time, reducedMotion ? 20 : now / 1000);
        sky.gl.uniform1f(sky.night, night);
        sky.gl.drawArrays(sky.gl.TRIANGLES, 0, 3);
    }

    // Browsers allow only a few drawing contexts at once, so a finished one is given back.
    const release = () => sky.gl.getExtension('WEBGL_lose_context')?.loseContext();

    if (reducedMotion) {
        // A still sky that is only redrawn when something changes it.
        const redraw = () => {
            night = targetNight();
            draw(0);
        };
        const themeObserver = new MutationObserver(redraw);
        redraw();
        themeObserver.observe(root, { attributeFilter: ['data-theme'] });
        window.addEventListener('resize', redraw);
        window.addEventListener('scroll', redraw, { passive: true });

        return () => {
            themeObserver.disconnect();
            window.removeEventListener('resize', redraw);
            window.removeEventListener('scroll', redraw);
            release();
        };
    }

    // Clouds move slowly, so 30 frames a second is enough and spares the battery.
    const frameLength = 1000 / 30;
    let previous = 0;
    let nextFrame = 0;

    const frame = (now) => {
        nextFrame = requestAnimationFrame(frame);
        const elapsed = now - previous;

        if (elapsed < frameLength) {
            return;
        }

        previous = now;
        night += (targetNight() - night) * Math.min(1, Math.min(elapsed, 100) / 260);
        draw(now);
    };

    nextFrame = requestAnimationFrame(frame);

    return () => {
        cancelAnimationFrame(nextFrame);
        release();
    };
}
