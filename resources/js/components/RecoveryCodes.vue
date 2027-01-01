<script setup>
import AlertBox from './AlertBox.vue';

// New recovery codes, which the server gives out only once.
defineProps({ codes: { type: Array, required: true } });
</script>

<template>
    <AlertBox tone="warning">Store these somewhere safe. Each code works once, and you will not see them again.</AlertBox>
    <ul class="recovery-codes" aria-label="Recovery codes">
        <li v-for="code in codes" :key="code"><code>{{ code }}</code></li>
    </ul>
</template>
