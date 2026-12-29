<script setup>
import { Head } from '@inertiajs/vue3';
import AppHeader from '../components/AppHeader.vue';
import SectionTabs from '../components/SectionTabs.vue';
import ToastRegion from '../components/ToastRegion.vue';

// The frame of every page except the home page and the cards in AuthLayout: top bar, section tabs and page heading.
// Slots: "media" (a logo beside the heading), "subtitle" (a short line right under it), "action" (a button across from the heading) and "header" (below it).
defineProps({
    title: { type: String, required: true },
    heading: { type: String, default: null },
    description: { type: String, default: null },
    // "account" or "admin".
    tabs: { type: String, default: null },
    minimal: Boolean,
    // For the public legal pages: a large heading. All other pages share the sizes under "page--app" in layout.css.
    reading: Boolean,
});
</script>

<template>
    <Head :title="title" />
    <a class="skip-link" href="#main-content">Skip to content</a>
    <AppHeader :minimal="minimal" />
    <main id="main-content" :class="['page', { 'page--app': !reading }]">
        <SectionTabs v-if="tabs" :section="tabs" />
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
    <ToastRegion />
</template>
