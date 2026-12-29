<script setup>
import ToastMessage from './ToastMessage.vue';
import { toasts } from '../composables/useToasts';

// "sticky" keeps success messages until they are closed.
defineProps({ sticky: Boolean });
</script>

<template>
    <div class="toasts">
        <ToastMessage v-for="toast in toasts" :key="toast.id" :toast="toast" :sticky="sticky" />
    </div>
</template>
