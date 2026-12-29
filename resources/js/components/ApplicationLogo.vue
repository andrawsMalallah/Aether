<script setup>
import { computed } from 'vue';

const props = defineProps({ name: { type: String, required: true }, url: { type: String, default: null } });

// Array.from keeps characters outside the basic range, such as emoji, in one piece.
const initials = computed(() => Array.from(props.name.trim()).slice(0, 2).join('').toUpperCase());
</script>

<template>
    <img v-if="url" class="app-logo" :src="url" :alt="`${name} logo`" width="48" height="48">
    <span v-else class="app-logo app-logo--fallback" role="img" :aria-label="`${name} logo`">{{ initials }}</span>
</template>
