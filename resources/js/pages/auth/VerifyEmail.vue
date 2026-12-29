<script setup>
import { useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import { useSignOut } from '../../composables/useSignOut';
import { route } from '../../routes';

const linkForm = useForm({});
const { form: signOutForm, signOut } = useSignOut();
</script>

<template>
    <AuthLayout title="Verify your email" description="Open the link we sent to your email address to start using your account.">
        <form @submit.prevent="linkForm.post(route('verification.send'))">
            <BaseButton class="button--full" :processing="linkForm.processing">Send another verification link</BaseButton>
        </form>
        <form @submit.prevent="signOut">
            <BaseButton variant="secondary" class="button--full" :processing="signOutForm.processing">Sign out</BaseButton>
        </form>
    </AuthLayout>
</template>
