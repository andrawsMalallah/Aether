<script setup>
defineProps({ tone: { type: String, default: 'info' } });
</script>

<!-- The span keeps text and inline code together; the alert itself lays out its icon in columns. -->
<template>
    <p :class="['alert', { 'alert--warning': tone === 'warning' }]"><span><slot /></span></p>
</template>
