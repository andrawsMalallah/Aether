<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import AlertBox from '../../components/AlertBox.vue';
import BaseButton from '../../components/BaseButton.vue';
import RecoveryCodes from '../../components/RecoveryCodes.vue';
import SecretUnavailable from '../../components/SecretUnavailable.vue';
import TwoFactorSetup from '../../components/TwoFactorSetup.vue';
import { useSignOut } from '../../composables/useSignOut';
import { useTwoFactorSecrets } from '../../composables/useTwoFactorSecrets';
import { route } from '../../routes';

const props = defineProps({
    twoFactorEnabled: Boolean,
    setupPending: Boolean,
    recoveryCodesReady: Boolean,
});

const { setup, recoveryCodes, recoveryCodesLost, failed, reveal } = useTwoFactorSecrets(props);
const enableForm = useForm({});
const { form: signOutForm, signOut } = useSignOut();

const title = computed(() => (props.twoFactorEnabled ? 'Save your recovery codes' : 'Protect your account'));
const description = computed(() => (props.twoFactorEnabled ? 'They let you sign in when you do not have your phone.' : null));
</script>

<template>
    <AuthLayout :title="title" :description="description">
        <template v-if="twoFactorEnabled">
            <SecretUnavailable v-if="failed" @retry="reveal" />
            <RecoveryCodes v-if="recoveryCodes.length" :codes="recoveryCodes" />
            <AlertBox v-else-if="recoveryCodesLost" tone="warning">Your codes can no longer be shown. Continue, then make new ones under Privacy &amp; security → 2FA.</AlertBox>
            <BaseButton v-if="recoveryCodes.length || recoveryCodesLost" :href="route('account.overview')" class="button--full">Continue</BaseButton>
        </template>
        <template v-else>
            <TwoFactorSetup v-if="setupPending" :setup="setup" :failed="failed" :confirm-action="route('account.two-factor.confirm')" :cancel-action="route('account.two-factor.disable')" @retry="reveal" />
            <form v-else @submit.prevent="enableForm.post(route('account.two-factor.enable'))">
                <BaseButton class="button--full" :processing="enableForm.processing">Set up two-factor authentication</BaseButton>
            </form>
            <form @submit.prevent="signOut">
                <BaseButton variant="secondary" class="button--full" :processing="signOutForm.processing">Sign out</BaseButton>
            </form>
        </template>
    </AuthLayout>
</template>
