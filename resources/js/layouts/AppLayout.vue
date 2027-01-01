<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppHeader from '../components/AppHeader.vue';
import AppSidebar from '../components/AppSidebar.vue';
import ToastRegion from '../components/ToastRegion.vue';

// Frame of most pages. Slots: "media", "subtitle", "action" and "header".
const props = defineProps({
    title: { type: String, required: true },
    heading: { type: String, default: null },
    description: { type: String, default: null },
    // For an account waiting to be deleted: only the brand and theme switch.
    minimal: Boolean,
    // Large heading for the public legal pages.
    reading: Boolean,
});

// Signed-in pages have the sidebar. The legal pages, and an account waiting to be deleted, keep the top bar.
const hasSidebar = computed(() => !props.reading && !props.minimal);
// On a phone the sidebar slides over the page, which then stops taking clicks and focus.
const menuOpen = ref(false);
</script>

<template>
    <Head :title="title" />
    <a class="skip-link" href="#main-content">Skip to content</a>
    <AppHeader v-if="!hasSidebar" :minimal="minimal" />
    <div :class="hasSidebar ? 'shell' : 'unframed'">
        <AppSidebar v-if="hasSidebar" v-model:open="menuOpen" />
        <main id="main-content" :class="['page', { 'page--app': !reading }]" :inert="menuOpen">
            <header class="page-header">
                <div class="page-header__row">
                    <div class="page-header__text">
                        <div class="page-header__title">
                            <slot name="media" />
                            <div class="page-header__name">
                                <h1>{{ heading ?? title }}</h1>
                                <slot name="subtitle" />
                            </div>
                        </div>
                        <p v-if="description" class="page-header__description">{{ description }}</p>
                    </div>
                    <slot name="action" />
                </div>
                <slot name="header" />
            </header>
            <slot />
        </main>
    </div>
    <ToastRegion />
</template>
