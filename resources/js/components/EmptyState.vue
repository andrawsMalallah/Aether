<script setup>
defineProps({ title: { type: String, default: null } });
</script>

<template>
    <div class="empty">
        <h2 v-if="title">{{ title }}</h2>
        <p class="muted"><slot /></p>
    </div>
</template>
