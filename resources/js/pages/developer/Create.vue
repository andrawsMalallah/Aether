<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import ApplicationFields from '../../components/ApplicationFields.vue';
import BaseButton from '../../components/BaseButton.vue';
import { route } from '../../routes';

const props = defineProps({ scopes: { type: [Object, Array], required: true }, machine: Boolean });

// The server refuses callbacks and identity permissions for a Machine application.
const form = useForm(props.machine
    ? { app_type: 'm2m', name: '', homepage_url: '' }
    : { app_type: 'web', name: '', homepage_url: '', redirect_urls: '', scopes: ['openid'] });
</script>

<template>
    <AppLayout :title="machine ? 'Register a service' : 'Register an app'"
        :description="machine ? 'For a server or background job that calls APIs on its own. Nobody signs in to it.' : 'Let people sign in to your app with their Aether account.'">
        <template #header>
            <p v-if="machine">Do people sign in to it? <Link :href="route('developer.apps.create')">Register an app instead</Link></p>
            <p v-else>Nobody signs in to it? <Link :href="route('developer.apps.machine.create')">Register a service instead</Link></p>
        </template>

        <form class="stack" @submit.prevent="form.post(route('developer.apps.store'))">
            <ApplicationFields :form="form" :scopes="scopes" :machine="machine" />
            <p class="muted">{{ machine ? 'Your service starts in Testing. It can call APIs once an administrator approves it.' : 'Your app starts in Testing, so only you can sign in at first. You decide when it goes live.' }}</p>
            <BaseButton :processing="form.processing">{{ machine ? 'Register service' : 'Register app' }}</BaseButton>
        </form>
    </AppLayout>
</template>
