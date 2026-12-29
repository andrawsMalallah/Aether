<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import BaseButton from '../BaseButton.vue';
import PagePanel from '../PagePanel.vue';
import RecordItem from '../RecordItem.vue';
import StatusBadge from '../StatusBadge.vue';
import { prefersReducedMotion } from '../../composables/useReducedMotion';

// Example protection: a changing six-digit code and a session that can be ended.
const CODE_LIFETIME = 6000;
const code = ref('482913');
const round = ref(0);
const timeLeft = ref(null);
const phone = ref('active');
let nextFrame = 0;
let interval = null;
let removal = null;

function tick() {
    const now = Date.now();
    const newRound = Math.floor(now / CODE_LIFETIME);

    if (newRound !== round.value) {
        round.value = newRound;
        code.value = String(100000 + ((newRound * 738197) % 900000));
    }

    // Written directly, because it changes on every screen frame.
    timeLeft.value.value = 1 - (now % CODE_LIFETIME) / CODE_LIFETIME;
}

function revoke() {
    phone.value = 'leaving';
    removal = setTimeout(() => { phone.value = 'gone'; }, 400);
}

onMounted(() => {
    if (prefersReducedMotion()) {
        tick();
        interval = setInterval(tick, 100);

        return;
    }

    // Once per screen frame: a slower timer makes the bar move in visible jumps.
    const frame = () => {
        tick();
        nextFrame = requestAnimationFrame(frame);
    };
    frame();
});
onBeforeUnmount(() => {
    cancelAnimationFrame(nextFrame);
    clearInterval(interval);
    clearTimeout(removal);
});
</script>

<template>
    <div class="guard">
        <PagePanel id="guard-two-factor" title="Two-factor authentication" description="A fresh six-digit code from your phone, with recovery codes if you lose it.">
            <div class="digits" aria-hidden="true">
                <!-- A new key replaces the digit, which starts its animation again. -->
                <span v-for="(digit, index) in code" :key="`${round}-${index}`" class="digit digit--changed">{{ digit }}</span>
            </div>
            <progress ref="timeLeft" class="digits-timer" max="1" aria-hidden="true" />
        </PagePanel>
        <PagePanel id="guard-sessions" title="Sessions" description="Example devices.">
            <ul class="records">
                <RecordItem title="Chrome on Windows" :level="3">
                    <p class="record__meta">192.0.2.14 · active now</p>
                    <template #side><StatusBadge status="This session" /></template>
                </RecordItem>
                <RecordItem v-if="phone !== 'gone'" title="Safari on iPhone" :level="3" :class="{ 'record--leaving': phone === 'leaving' }">
                    <p class="record__meta">192.0.2.80 · yesterday</p>
                    <template #side><BaseButton type="button" variant="danger" size="small" @click="revoke">Revoke</BaseButton></template>
                </RecordItem>
            </ul>
        </PagePanel>
    </div>
</template>
