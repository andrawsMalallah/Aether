<script setup>
defineProps({ columns: Boolean });
</script>

<template>
    <dl :class="['facts', { 'facts--columns': columns }]"><slot /></dl>
</template>
