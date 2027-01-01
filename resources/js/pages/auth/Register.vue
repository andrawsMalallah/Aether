<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import CheckboxField from '../../components/CheckboxField.vue';
import PasswordField from '../../components/PasswordField.vue';
import TextField from '../../components/TextField.vue';
import { firstMessage } from '../../utils/fieldError';
import { route } from '../../routes';

// Administrators can close sign-ups for a while.
defineProps({ open: { type: Boolean, required: true } });

const passwords = ['password', 'password_confirmation'];
// Remembered in the browser's encrypted history, so reading the terms does not empty the form.
const form = useForm('register', { name: '', email: '', password: '', password_confirmation: '', terms: false })
    .dontRemember(...passwords);

function createAccount() {
    form.post(route('register.store'), { onError: () => form.reset(...passwords) });
}
</script>

<template>
    <AuthLayout v-if="!open" title="Sign-ups are closed" description="Nobody can create a new account right now. Please try again later.">
        <p>Already registered? <Link :href="route('login')">Sign in</Link></p>
    </AuthLayout>
    <AuthLayout v-else title="Create an account" description="One account for the applications you trust.">
        <form @submit.prevent="createAccount">
            <TextField v-model="form.name" name="name" label="Name" autocomplete="name" required autofocus maxlength="255" :error="form.errors.name" />
            <TextField v-model="form.email" name="email" label="Email address" type="email" autocomplete="email" required maxlength="255" :error="form.errors.email" />
            <PasswordField v-model="form.password" name="password" label="Password" autocomplete="new-password" required minlength="8" :error="form.errors.password" />
            <PasswordField v-model="form.password_confirmation" name="password_confirmation" label="Confirm password" autocomplete="new-password" required :error="form.errors.password_confirmation" />
            <div>
                <CheckboxField v-model="form.terms" name="terms" required :aria-invalid="form.errors.terms ? 'true' : 'false'" :aria-describedby="form.errors.terms ? 'terms-error' : undefined">I agree to the <Link :href="route('terms')">terms of service</Link> and <Link :href="route('privacy')">privacy policy</Link>.</CheckboxField>
                <p v-if="form.errors.terms" id="terms-error" class="field__error" role="alert">{{ firstMessage(form.errors.terms) }}</p>
            </div>
            <BaseButton class="button--full" :processing="form.processing">Create account</BaseButton>
        </form>
        <p>Already registered? <Link :href="route('login')">Sign in</Link></p>
    </AuthLayout>
</template>
