<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import BaseButton from '../BaseButton.vue';
import { prefersReducedMotion } from '../../composables/useReducedMotion';

// Example apps circling the account. Nothing here is real and nothing is sent anywhere.
const apps = reactive([
    { name: 'Sample Notes', letter: 'N', reads: 'your name and email address', ring: 0, angle: 3.5, connected: true },
    { name: 'Sample Calendar', letter: 'C', reads: 'your name', ring: 0, angle: 0.4, connected: true },
    { name: 'Sample Shop', letter: 'S', reads: 'your email address', ring: 1, angle: 5.6, connected: true },
    { name: 'Sample Studio', letter: 'T', reads: 'your name and email address', ring: 1, angle: 2.55, connected: true },
    { name: 'Sample Reader', letter: 'R', reads: 'only that you are you', ring: 1, angle: 0.9, connected: true },
]);
const selected = ref(apps[0]);
const access = computed(() => selected.value.connected ? `Can read ${selected.value.reads}.` : 'Disconnected. Its access has been withdrawn.');

const stage = ref(null);
const beam = ref(null);
const rings = ref([]);
const planets = ref([]);
const geometry = { centreX: 0, centreY: 0, radii: [[0, 0], [0, 0]] };
let spin = 0;
let hovering = false;
let nextFrame = 0;

function measure() {
    const { clientWidth: width, clientHeight: height } = stage.value;
    const narrow = width < 620;
    geometry.centreX = width / 2;
    geometry.centreY = height / 2;
    geometry.radii = [
        [width * (narrow ? 0.3 : 0.25), height * 0.25],
        [width * (narrow ? 0.36 : 0.43), height * 0.43],
    ];
    rings.value.forEach((ellipse, ring) => {
        ellipse.setAttribute('cx', geometry.centreX);
        ellipse.setAttribute('cy', geometry.centreY);
        ellipse.setAttribute('rx', geometry.radii[ring][0]);
        ellipse.setAttribute('ry', geometry.radii[ring][1]);
    });
}

// Positions change on every screen frame, so they are written directly instead of through Vue.
function place() {
    apps.forEach((app, index) => {
        const planet = planets.value[index];
        const angle = app.angle + spin * (app.ring ? 0.7 : 1);
        const reach = app.connected ? 1 : 1.12;
        const half = planet.offsetWidth / 2;
        const rawX = geometry.centreX + Math.cos(angle) * geometry.radii[app.ring][0] * reach;
        const x = Math.max(half + 6, Math.min(stage.value.clientWidth - half - 6, rawX));
        const y = geometry.centreY + Math.sin(angle) * geometry.radii[app.ring][1] * reach;
        planet.style.transform = `translate(${x - half}px, ${y - planet.offsetHeight / 2}px)`;

        if (app === selected.value) {
            beam.value.setAttribute('x1', geometry.centreX);
            beam.value.setAttribute('y1', geometry.centreY);
            beam.value.setAttribute('x2', x);
            beam.value.setAttribute('y2', y);
            beam.value.style.opacity = app.connected ? 1 : 0;
        }
    });
}

function resize() {
    // Waiting for the fonts can outlast the page.
    if (stage.value) {
        measure();
        place();
    }
}

function choose(app) {
    selected.value = app;
    place();
}

function toggle() {
    selected.value.connected = !selected.value.connected;
    place();
}

onMounted(() => {
    resize();
    window.addEventListener('resize', resize);
    document.fonts.ready.then(resize);

    if (prefersReducedMotion()) {
        return;
    }

    let previous = performance.now();
    const frame = (now) => {
        // Nothing to move while the page hides it on a small screen.
        if (!hovering && stage.value.clientWidth > 0) {
            spin += Math.min(now - previous, 50) * 0.000045;
            place();
        }

        previous = now;
        nextFrame = requestAnimationFrame(frame);
    };
    nextFrame = requestAnimationFrame(frame);
});
onBeforeUnmount(() => {
    cancelAnimationFrame(nextFrame);
    window.removeEventListener('resize', resize);
});
</script>

<template>
    <div ref="stage" class="orbit" @pointerenter="hovering = true" @pointerleave="hovering = false">
        <svg class="orbit__rings" aria-hidden="true">
            <ellipse v-for="ring in 2" :key="ring" ref="rings" />
            <line ref="beam" class="orbit__beam" />
        </svg>
        <div class="orbit__sun"><div><b>You</b>one account</div></div>
        <button v-for="app in apps" :key="app.name" ref="planets" type="button" :class="['planet', { 'planet--off': !app.connected }]" :aria-label="app.name"
            :aria-pressed="app === selected" @click="choose(app)">
            <span class="planet__letter" aria-hidden="true">{{ app.letter }}</span>{{ app.name.replace('Sample ', '') }}
        </button>
    </div>
    <div class="inspector" aria-live="polite">
        <div><b>{{ selected.name }}</b><span>{{ access }}</span></div>
        <BaseButton type="button" variant="secondary" size="small" @click="toggle">{{ selected.connected ? 'Disconnect' : 'Connect again' }}</BaseButton>
    </div>
    <p class="orbit__note">Try it: choose an app, then disconnect it. Apps shown are examples.</p>
</template>
