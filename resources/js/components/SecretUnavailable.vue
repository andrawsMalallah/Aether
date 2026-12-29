<script setup>
import AlertBox from './AlertBox.vue';
import BaseButton from './BaseButton.vue';

// Shown when a one-time secret could not be fetched. The server keeps it until it has been shown.
defineEmits(['retry']);
</script>

<template>
    <AlertBox tone="warning" role="alert">These details could not be loaded. Check your connection and try again.</AlertBox>
    <BaseButton type="button" variant="secondary" @click="$emit('retry')">Try again</BaseButton>
</template>
