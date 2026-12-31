<script setup>
import AppIcon from './AppIcon.vue';
import { copyText } from '../utils/copyText';

defineProps({
    value: { type: String, required: true },
    // What a screen reader hears, such as "Copy Client ID".
    label: { type: String, required: true },
});
</script>

<template>
    <button type="button" class="icon-button tooltip-anchor" :aria-label="label" @click="copyText(value)">
        <AppIcon name="copy" /><span class="tooltip" aria-hidden="true">Copy</span>
    </button>
</template>
