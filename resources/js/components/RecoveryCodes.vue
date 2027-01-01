<script setup>
import AlertBox from './AlertBox.vue';
import AppIcon from './AppIcon.vue';
import BaseButton from './BaseButton.vue';
import { copyText } from '../utils/copyText';

// New recovery codes, which the server gives out only once.
defineProps({ codes: { type: Array, required: true } });
</script>

<template>
    <AlertBox tone="warning">Store these somewhere safe. Each code works once, and you will not see them again.</AlertBox>
    <ul class="recovery-codes" aria-label="Recovery codes">
        <li v-for="code in codes" :key="code"><code>{{ code }}</code></li>
    </ul>
    <BaseButton type="button" variant="secondary" class="recovery-codes__copy" @click="copyText(codes.join('\n'))"><AppIcon name="copy" />Copy codes</BaseButton>
</template>
