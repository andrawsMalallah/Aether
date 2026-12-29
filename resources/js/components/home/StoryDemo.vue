<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import AppMark from '../AppMark.vue';
import BaseButton from '../BaseButton.vue';
import { prefersReducedMotion } from '../../composables/useReducedMotion';

// The three moments of a sign-in. They play by themselves until the visitor takes over.
const steps = [
    { title: 'The app asks', text: 'You choose “Sign in with Aether” in the app you are using.' },
    { title: 'You read and decide', text: 'Aether lists exactly what will be shared. Allow it or deny it.' },
    { title: 'You are in', text: 'The app receives only what you allowed. It never sees your password.' },
];
const story = ref(null);
const current = ref(0);
const paused = ref(prefersReducedMotion());
let timer = null;
let observer = null;

function choose(step) {
    clearInterval(timer);
    paused.value = true;
    current.value = step;
}

const windowState = (position) => ({ 'story__window--on': current.value === position, 'story__window--done': position < current.value });

onMounted(() => {
    if (paused.value) {
        return;
    }

    observer = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) {
            return;
        }

        observer.disconnect();

        if (!paused.value) {
            timer = setInterval(() => { current.value = (current.value + 1) % steps.length; }, 4500);
        }
    }, { threshold: 0.3 });
    observer.observe(story.value);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    observer?.disconnect();
});
</script>

<template>
    <div ref="story" :class="['story', { 'story--paused': paused }]">
        <div class="story__steps wide-only" role="tablist" aria-label="Sign-in steps">
            <button v-for="(step, index) in steps" :key="step.title" type="button" class="story__step" role="tab" :aria-selected="current === index" @click="choose(index)">
                <h3>{{ step.title }}</h3>
                <p>{{ step.text }}</p>
                <span class="story__progress" aria-hidden="true" />
            </button>
        </div>
        <div class="story__stage">
            <div :class="['story__window', windowState(0)]" :inert="current !== 0">
                <span class="app-logo app-logo--fallback" aria-hidden="true">N</span>
                <h3>Sample Notes</h3>
                <p class="muted">Your notes, on every device.</p>
                <BaseButton type="button" @click="choose(1)">Sign in with Aether</BaseButton>
            </div>
            <div :class="['story__window', windowState(1)]" :inert="current !== 1">
                <AppMark />
                <h3>Continue to Sample Notes</h3>
                <p class="muted">Signed in as you@example.com</p>
                <ul class="scopes">
                    <li>Confirm who you are</li>
                    <li>Read your name</li>
                    <li>Read your email address</li>
                </ul>
                <div class="actions actions--centred">
                    <BaseButton type="button" @click="choose(2)">Allow</BaseButton>
                    <BaseButton type="button" variant="secondary" @click="choose(0)">Deny</BaseButton>
                </div>
            </div>
            <div :class="['story__window', windowState(2)]" :inert="current !== 2">
                <span class="app-logo app-logo--fallback" aria-hidden="true">N</span>
                <h3>Hello, Sara</h3>
                <p class="muted">Sample Notes knows your name and email address. Nothing else.</p>
                <BaseButton type="button" variant="secondary" @click="choose(0)">Start again</BaseButton>
            </div>
        </div>
    </div>
</template>
