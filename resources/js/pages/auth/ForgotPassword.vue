<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import TextField from '../../components/TextField.vue';
import { route } from '../../routes';

const form = useForm({ email: '' });

function requestLink() {
    form.post(route('password.email'), { onSuccess: () => form.reset() });
}
</script>

<template>
    <AuthLayout title="Reset your password" description="Enter your email address to request a reset link.">
        <form @submit.prevent="requestLink">
            <TextField v-model="form.email" name="email" label="Email address" type="email" autocomplete="email" required autofocus :error="form.errors.email" />
            <BaseButton class="button--full" :processing="form.processing">Send reset link</BaseButton>
        </form>
        <p><Link :href="route('login')">Back to sign in</Link></p>
    </AuthLayout>
</template>
