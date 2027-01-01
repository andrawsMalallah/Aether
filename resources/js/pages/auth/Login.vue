<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import CheckboxField from '../../components/CheckboxField.vue';
import PasswordField from '../../components/PasswordField.vue';
import TextField from '../../components/TextField.vue';
import { route } from '../../routes';

const form = useForm({ email: '', password: '', remember: false });

function signIn() {
    form.post(route('login.store'), { onError: () => form.reset('password') });
}
</script>

<template>
    <AuthLayout title="Sign in" description="Use your Aether account to continue.">
        <form @submit.prevent="signIn">
            <TextField v-model="form.email" name="email" label="Email address" type="email" autocomplete="username" required autofocus :error="form.errors.email" />
            <PasswordField v-model="form.password" name="password" label="Password" autocomplete="current-password" required :error="form.errors.password" />
            <div class="between"><Link :href="route('password.request')">Forgot password?</Link></div>
            <CheckboxField v-model="form.remember" name="remember">Keep me signed in on this device</CheckboxField>
            <BaseButton class="button--full" :processing="form.processing">Sign in</BaseButton>
        </form>
        <p>New to Aether? <Link :href="route('register')">Create an account</Link></p>
    </AuthLayout>
</template>
