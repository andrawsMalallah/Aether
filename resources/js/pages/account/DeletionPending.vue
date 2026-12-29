<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import FriendlyDate from '../../components/FriendlyDate.vue';
import PagePanel from '../../components/PagePanel.vue';
import { firstMessage } from '../../composables/fieldError';
import { useSignOut } from '../../composables/useSignOut';
import { route } from '../../routes';

defineProps({ deletion: { type: Object, required: true } });

const cancelForm = useForm({ confirm: true });
const { form: signOutForm, signOut } = useSignOut();
</script>

<template>
    <AppLayout title="Account deletion pending" minimal>
        <PagePanel>
            <p>Your account is closed. We will erase your data on or after <FriendlyDate :value="deletion.due_at" inline />.</p>
            <p>You can still cancel before then. You will need to sign in and connect your apps again.</p>
            <form class="stack" @submit.prevent="cancelForm.post(route('account.deletion.cancel'))">
                <p v-if="cancelForm.errors.confirm" class="field__error" role="alert">{{ firstMessage(cancelForm.errors.confirm) }}</p>
                <BaseButton :processing="cancelForm.processing">Cancel account deletion</BaseButton>
            </form>
            <form @submit.prevent="signOut">
                <BaseButton variant="secondary" :processing="signOutForm.processing">Sign out</BaseButton>
            </form>
        </PagePanel>
    </AppLayout>
</template>
