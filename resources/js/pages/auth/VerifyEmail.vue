<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import PasswordField from '../../components/PasswordField.vue';
import TextField from '../../components/TextField.vue';
import { useSignOut } from '../../composables/useSignOut';
import { route } from '../../routes';

defineProps({
    // The address that waits for its link to be opened.
    address: { type: String, required: true },
    // Only a change can be cancelled. A first address has to be verified.
    canCancel: Boolean,
});

const linkForm = useForm({});
const cancelForm = useForm({});
const addressForm = useForm({ email: '', current_password: '' });
const correcting = ref(false);
const { form: signOutForm, signOut } = useSignOut();

function correctAddress() {
    addressForm.put(route('verification.address.update'), {
        onSuccess: () => {
            addressForm.reset();
            correcting.value = false;
        },
        onError: () => addressForm.reset('current_password'),
    });
}
</script>

<template>
    <AuthLayout title="Verify your email" :description="`Open the link we sent to ${address}. Your account opens once that is done.`">
        <form v-if="correcting" @submit.prevent="correctAddress">
            <TextField v-model="addressForm.email" name="email" label="Correct email address" type="email" autocomplete="email" required autofocus :error="addressForm.errors.email" />
            <PasswordField v-model="addressForm.current_password" name="current_password" label="Your password" autocomplete="current-password" required :error="addressForm.errors.current_password" />
            <BaseButton class="button--full" :processing="addressForm.processing">Save and send a link</BaseButton>
            <BaseButton type="button" variant="secondary" class="button--full" @click="correcting = false">Back</BaseButton>
        </form>
        <template v-else>
            <form @submit.prevent="linkForm.post(route('verification.send'))">
                <BaseButton class="button--full" :processing="linkForm.processing">Send again</BaseButton>
            </form>
            <BaseButton type="button" variant="secondary" class="button--full" @click="correcting = true">Correct email</BaseButton>
            <form v-if="canCancel" @submit.prevent="cancelForm.delete(route('verification.address.cancel'))">
                <BaseButton variant="secondary" class="button--full" :processing="cancelForm.processing">Cancel email change</BaseButton>
            </form>
            <form @submit.prevent="signOut">
                <BaseButton variant="secondary" class="button--full" :processing="signOutForm.processing">Sign out</BaseButton>
            </form>
        </template>
    </AuthLayout>
</template>
