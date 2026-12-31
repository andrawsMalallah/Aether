<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import TextField from '../../components/TextField.vue';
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
            <TextField v-model="form.password" name="password" label="Password" type="password" autocomplete="current-password" required autofocus :error="form.errors.password" />
            <BaseButton class="button--full" :processing="form.processing">Continue</BaseButton>
        </form>
        <p><Link :href="route('account.overview')">Back to your account</Link></p>
    </AuthLayout>
</template>
