<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { prefersReducedMotion } from '../../composables/useReducedMotion';

// A section of the home page that fades in when it is scrolled into view.
defineProps({
    headingId: { type: String, required: true },
    title: { type: String, required: true },
    description: { type: String, required: true },
});

const section = ref(null);
const pending = ref(false);
const animated = ref(false);
let observer = null;

onMounted(() => {
    // Sections already on screen are never hidden.
    if (prefersReducedMotion() || section.value.getBoundingClientRect().top <= window.innerHeight) {
        return;
    }

    pending.value = true;
    animated.value = true;
    observer = new IntersectionObserver(([entry]) => {
        if (entry.isIntersecting) {
            pending.value = false;
            observer.disconnect();
        }
    }, { threshold: 0.12 });
    observer.observe(section.value);
});
onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
    <section ref="section" :class="['landing-section', { 'reveal-pending': pending, 'reveal-ready': animated }]" :aria-labelledby="headingId">
        <header>
            <h2 :id="headingId">{{ title }}</h2>
            <p>{{ description }}</p>
        </header>
        <slot />
    </section>
</template>
