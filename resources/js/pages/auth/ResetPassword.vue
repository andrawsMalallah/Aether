<script setup>
import { useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import PasswordField from '../../components/PasswordField.vue';
import TextField from '../../components/TextField.vue';
import { route } from '../../routes';

const props = defineProps({ token: { type: String, required: true }, email: { type: String, required: true } });

const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });

function resetPassword() {
    form.post(route('password.update'), { onError: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <AuthLayout title="Choose a new password" description="Use a password you have not used on another account. This signs you out everywhere and disconnects your apps.">
        <form @submit.prevent="resetPassword">
            <TextField v-model="form.email" name="email" label="Email address" type="email" autocomplete="username" required :error="form.errors.email" />
            <PasswordField v-model="form.password" name="password" label="New password" autocomplete="new-password" required minlength="8" :error="form.errors.password" />
            <PasswordField v-model="form.password_confirmation" name="password_confirmation" label="Confirm new password" autocomplete="new-password" required :error="form.errors.password_confirmation" />
            <BaseButton class="button--full" :processing="form.processing">Reset password</BaseButton>
        </form>
    </AuthLayout>
</template>
