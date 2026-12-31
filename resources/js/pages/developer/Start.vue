<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import PagePanel from '../../components/PagePanel.vue';
import { route } from '../../routes';

const form = useForm({});
</script>

<template>
    <AppLayout title="Developer access" heading="Build with Aether" description="Let people sign in to your apps with their Aether account.">
        <PagePanel id="developer" title="Become a developer" description="Register your app, copy its details and add a “Sign in with Aether” button. We guide you through each step.">
            <form @submit.prevent="form.post(route('account.developer.enable'))">
                <BaseButton :processing="form.processing">Become a developer</BaseButton>
            </form>
        </PagePanel>
    </AppLayout>
</template>
