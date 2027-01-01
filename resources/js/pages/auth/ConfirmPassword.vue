<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import PasswordField from '../../components/PasswordField.vue';
import { route } from '../../routes';

defineProps({ validMinutes: { type: Number, required: true } });

const form = useForm({ password: '' });

function submit() {
    form.post(route('password.confirm.store'), { onError: () => form.reset() });
}
</script>

<template>
    <AuthLayout title="Confirm your password" :description="`We will not ask again for ${validMinutes} minutes.`">
        <form @submit.prevent="submit">
            <PasswordField v-model="form.password" name="password" label="Password" autocomplete="current-password" required autofocus :error="form.errors.password" />
            <BaseButton class="button--full" :processing="form.processing">Continue</BaseButton>
        </form>
        <p><Link :href="route('account.overview')">Back to your account</Link></p>
    </AuthLayout>
</template>
