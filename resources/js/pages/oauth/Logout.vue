<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import AlertBox from '../../components/AlertBox.vue';
import BaseButton from '../../components/BaseButton.vue';
import { route } from '../../routes';

// An app sent this person here after they signed out of it.
const props = defineProps({
    // Null when nobody is signed in to Aether in this browser.
    email: { type: String, default: null },
    // Null when Aether does not know which app asks.
    application: { type: String, default: null },
    // Where the app wants the person next. Null when it gave no address, or one it never registered.
    returnUrl: { type: String, default: null },
    addressRefused: Boolean,
    // What the server needs to find that address again.
    answer: { type: [Object, Array], required: true },
});

const form = useForm({ ...props.answer });
const description = computed(() => props.email === null
    ? 'Nobody is signed in to Aether in this browser.'
    : `${props.application ?? 'An app'} asks if you want to sign out of Aether too.`);
</script>

<template>
    <AuthLayout :title="email === null ? 'You are signed out' : 'Sign out of Aether?'" :description="description">
        <AlertBox v-if="addressRefused" tone="warning">The app gave an address that Aether does not know, so you cannot go back to it from here.</AlertBox>
        <template v-if="email !== null">
            <p class="muted breakable">Signed in as {{ email }}</p>
            <p>This signs you out in this browser. Other apps you use may stay signed in.</p>
            <form @submit.prevent="form.post(route('passport.logout.confirm'))">
                <BaseButton class="button--full" :processing="form.processing">Sign out</BaseButton>
            </form>
            <BaseButton variant="secondary" class="button--full" :href="returnUrl ?? route('account.overview')" :external="returnUrl !== null">Stay signed in</BaseButton>
        </template>
        <BaseButton v-else :href="route('home')" class="button--full">Go to Aether</BaseButton>
    </AuthLayout>
</template>
