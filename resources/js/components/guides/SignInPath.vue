<script setup>
// What happens after someone presses the sign-in button, as a short row of stops.
defineProps({ stops: { type: Array, required: true } });
</script>

<template>
    <ol class="sign-in-path">
        <li v-for="stop in stops" :key="stop">{{ stop }}</li>
    </ol>
</template>
