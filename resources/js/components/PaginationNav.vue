<script setup>
import AppIcon from './AppIcon.vue';
import BaseButton from './BaseButton.vue';

// Takes a Laravel paginator as it arrives in the page data.
defineProps({ paginator: { type: Object, required: true }, label: { type: String, required: true } });
</script>

<template>
    <nav v-if="paginator.last_page > 1" class="pagination" :aria-label="label">
        <p class="pagination__count">{{ paginator.from }}–{{ paginator.to }} of {{ paginator.total }}</p>
        <div class="pagination__steps">
            <!-- A step that leads nowhere stays in place, switched off, so the other one never moves. -->
            <BaseButton v-if="paginator.prev_page_url" variant="secondary" :href="paginator.prev_page_url" rel="prev"><AppIcon name="left" />Previous</BaseButton>
            <BaseButton v-else type="button" variant="secondary" rel="prev" disabled><AppIcon name="left" />Previous</BaseButton>
            <BaseButton v-if="paginator.next_page_url" variant="secondary" :href="paginator.next_page_url" rel="next">Next<AppIcon name="right" /></BaseButton>
            <BaseButton v-else type="button" variant="secondary" rel="next" disabled>Next<AppIcon name="right" /></BaseButton>
        </div>
    </nav>
</template>
