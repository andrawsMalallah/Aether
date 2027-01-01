<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppMark from '../components/AppMark.vue';
import SkyBackground from '../components/SkyBackground.vue';
import ToastRegion from '../components/ToastRegion.vue';
import { route } from '../routes';

// The centred card under an open sky: the sign-in family, app consent and the error pages.
// There is no top bar, so the logo in the card is the way back to the home page.
defineProps({ title: { type: String, required: true }, description: { type: String, default: null } });
</script>

<template>
    <Head :title="title" />
    <a class="skip-link" href="#main-content">Skip to content</a>
    <SkyBackground class="sky--screen">
        <main id="main-content" class="auth">
            <section class="auth-card" aria-labelledby="auth-title">
                <Link class="auth-card__home" :href="route('home')" aria-label="Aether home">
                    <AppMark />
                </Link>
                <div>
                    <h1 id="auth-title">{{ title }}</h1>
                    <p v-if="description" class="auth-card__description">{{ description }}</p>
                </div>
                <slot />
            </section>
        </main>
    </SkyBackground>
    <ToastRegion sticky />
</template>
