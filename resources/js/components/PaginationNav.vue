<script setup>
import BaseButton from './BaseButton.vue';

// Takes a Laravel paginator as it arrives in the page data.
defineProps({ paginator: { type: Object, required: true }, label: { type: String, required: true } });
</script>

<template>
    <nav v-if="paginator.last_page > 1" class="pagination" :aria-label="label">
        <BaseButton v-if="paginator.prev_page_url" variant="secondary" :href="paginator.prev_page_url" rel="prev">Previous</BaseButton>
        <span>Page {{ paginator.current_page }} of {{ paginator.last_page }}</span>
        <BaseButton v-if="paginator.next_page_url" variant="secondary" :href="paginator.next_page_url" rel="next">Next</BaseButton>
    </nav>
</template>
