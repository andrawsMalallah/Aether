<script setup>
import { computed } from 'vue';

// A titled section of a page. The optional "aside" slot sits beside the heading.
const props = defineProps({
    title: { type: String, default: null },
    description: { type: String, default: null },
    tone: { type: String, default: null },
    id: { type: String, default: null },
});

const headingId = computed(() => props.title === null
    ? undefined
    : `${props.id ?? props.title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')}-title`);
</script>

<template>
    <section :class="['panel', 'stack', { 'panel--danger': tone === 'danger' }]" :aria-labelledby="headingId">
        <div v-if="title !== null" class="panel__header">
            <h2 :id="headingId">{{ title }}</h2>
            <slot name="aside" />
        </div>
        <p v-if="description" class="muted">{{ description }}</p>
        <slot />
    </section>
</template>
