<script setup>
import { onMounted, ref } from 'vue';

// theme.js switches the theme and renames the button afterwards; it is loaded before Vue on every page.
const label = ref('Switch theme');

onMounted(() => {
    label.value = document.documentElement.dataset.theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode';
});
</script>

<template>
    <button type="button" class="icon-button theme-toggle" data-theme-toggle :aria-label="label" :title="label">
        <span class="theme-toggle__orb" aria-hidden="true" />
    </button>
</template>
