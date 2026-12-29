<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import TextField from '../../components/TextField.vue';
import { route } from '../../routes';

const codeForm = useForm({ code: '' });
const recoveryForm = useForm({ recovery_code: '' });

function verify(form) {
    form.post(route('two-factor.login.store'), { onError: () => form.reset() });
}
</script>

<template>
    <AuthLayout title="Verify your sign-in" description="Enter the six-digit code from your authenticator app.">
        <form @submit.prevent="verify(codeForm)">
            <TextField v-model="codeForm.code" name="code" label="Authenticator code" type="password" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required autofocus :error="codeForm.errors.code" />
            <BaseButton class="button--full" :processing="codeForm.processing">Verify</BaseButton>
        </form>
        <details>
            <summary>Use a recovery code instead</summary>
            <form @submit.prevent="verify(recoveryForm)">
                <TextField v-model="recoveryForm.recovery_code" name="recovery_code" label="Recovery code" type="password" autocomplete="off" required :error="recoveryForm.errors.recovery_code" />
                <BaseButton class="button--full" :processing="recoveryForm.processing">Use recovery code</BaseButton>
            </form>
        </details>
        <p><Link :href="route('login')">Back to sign in</Link></p>
    </AuthLayout>
</template>
