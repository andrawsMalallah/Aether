<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import BaseButton from '../../../components/BaseButton.vue';
import PagePanel from '../../../components/PagePanel.vue';
import SelectField from '../../../components/SelectField.vue';
import PasswordField from '../../../components/PasswordField.vue';
import TextField from '../../../components/TextField.vue';
import { route } from '../../../routes';

const types = { user: 'A person who signs in to apps', admin: 'An administrator of Aether' };
const form = useForm({ name: '', email: '', type: '', password: '', password_confirmation: '' });

function createAccount() {
    form.post(route('admin.users.store'), { onError: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <AppLayout title="Create an account" description="Prepare an account for someone else. They make it their own at their first sign-in.">
        <form class="stack" @submit.prevent="createAccount">
            <PagePanel title="Account">
                <SelectField v-model="form.type" name="type" label="Who is it for?" placeholder="Choose one" :options="types" :error="form.errors.type"
                    :help="form.type === 'admin' ? 'Administrators only manage Aether: they have no apps and cannot sign in to any. All administrators, you too, are told by email.' : null" />
                <TextField v-model="form.name" name="name" label="Name" autocomplete="off" required maxlength="255" :error="form.errors.name" />
                <TextField v-model="form.email" name="email" label="Email address" type="email" autocomplete="off" required maxlength="255" help="It must be their own: they have to open a link we send to it." :error="form.errors.email" />
            </PagePanel>
            <PagePanel title="Temporary password" description="Aether does not send it. Give it to the person yourself. They have to choose their own right after signing in.">
                <PasswordField v-model="form.password" name="password" label="Temporary password" autocomplete="new-password" required minlength="8" :error="form.errors.password" />
                <PasswordField v-model="form.password_confirmation" name="password_confirmation" label="Confirm temporary password" autocomplete="new-password" required :error="form.errors.password_confirmation" />
            </PagePanel>
            <div class="actions">
                <BaseButton :processing="form.processing">Create account</BaseButton>
                <BaseButton variant="secondary" :href="route('admin.users.index')">Cancel</BaseButton>
            </div>
        </form>
    </AppLayout>
</template>
