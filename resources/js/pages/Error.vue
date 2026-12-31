<script setup>
import AuthLayout from '../layouts/AuthLayout.vue';
import BaseButton from '../components/BaseButton.vue';
import { route } from '../routes';

// Must not rely on shared data: some errors happen before it is prepared.
defineProps({ status: { type: Number, required: true }, heading: { type: String, required: true }, description: { type: String, required: true } });
</script>

<template>
    <AuthLayout :title="heading" :description="description">
        <p class="error-code">{{ status }}</p>
        <BaseButton :href="route('home')" class="button--full">Go to Aether home</BaseButton>
    </AuthLayout>
</template>
