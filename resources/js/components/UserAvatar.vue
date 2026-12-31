<script setup>
import { initials } from '../utils/initials';

// A person's photo, or their initials until there is one. The page around it sets the size with CSS.
defineProps({
    name: { type: String, required: true },
    url: { type: String, default: null },
    // Empty where the name stands right beside the photo.
    label: { type: String, default: '' },
    // The size in pixels, so the page keeps the space free while the photo loads.
    size: { type: Number, required: true },
});
</script>

<template>
    <img v-if="url" class="avatar" :src="url" :alt="label" :width="size" :height="size">
    <span v-else class="avatar avatar--initials" aria-hidden="true">{{ initials(name) }}</span>
</template>
