<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import PasswordField from '../../components/PasswordField.vue';
import TextField from '../../components/TextField.vue';
import { useSignOut } from '../../composables/useSignOut';
import { route } from '../../routes';

const props = defineProps({ asksPassword: Boolean, asksEmail: Boolean });

const form = useForm({ current_password: '', email: '', password: '', password_confirmation: '' });
const { form: signOutForm, signOut } = useSignOut();

const description = computed(() => {
    if (!props.asksPassword) {
        return 'This account still needs your own email address. We send it a link to confirm.';
    }

    return props.asksEmail
        ? 'This account was prepared for you. Choose your own email address and password to start using it.'
        : 'This account was prepared for you. Choose your own password to start using it.';
});

function save() {
    form.post(route('setup.account.store'), { onError: () => form.reset('current_password', 'password', 'password_confirmation') });
}
</script>

<template>
    <AuthLayout title="Make this account yours" :description="description">
        <form @submit.prevent="save">
            <PasswordField v-model="form.current_password" name="current_password" :label="asksPassword ? 'Temporary password' : 'Current password'" autocomplete="current-password" required autofocus :error="form.errors.current_password" />
            <TextField v-if="asksEmail" v-model="form.email" name="email" label="Your email address" type="email" autocomplete="email" required :error="form.errors.email" />
            <template v-if="asksPassword">
                <PasswordField v-model="form.password" name="password" label="New password" autocomplete="new-password" required minlength="8" :error="form.errors.password" />
                <PasswordField v-model="form.password_confirmation" name="password_confirmation" label="Confirm new password" autocomplete="new-password" required :error="form.errors.password_confirmation" />
            </template>
            <BaseButton class="button--full" :processing="form.processing">Save and continue</BaseButton>
        </form>
        <form @submit.prevent="signOut">
            <BaseButton variant="secondary" class="button--full" :processing="signOutForm.processing">Sign out</BaseButton>
        </form>
    </AuthLayout>
</template>
