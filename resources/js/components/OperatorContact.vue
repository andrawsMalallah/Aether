<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

// Whoever runs this Aether, with their address when they have set one (AETHER_CONTACT_EMAIL).
const page = usePage();
const email = computed(() => page.props.operatorEmail);
</script>

<template>
    <span>the Aether operator<template v-if="email">{{ ' (' }}<a :href="`mailto:${email}`">{{ email }}</a>)</template></span>
</template>
