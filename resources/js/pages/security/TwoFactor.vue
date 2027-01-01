<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import PagePanel from '../../components/PagePanel.vue';
import RecoveryCodes from '../../components/RecoveryCodes.vue';
import SecretUnavailable from '../../components/SecretUnavailable.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import TwoFactorSetup from '../../components/TwoFactorSetup.vue';
import { useTwoFactorSecrets } from '../../composables/useTwoFactorSecrets';
import { route } from '../../routes';

const props = defineProps({
    twoFactorEnabled: Boolean,
    // A phone waits for its first code: the first phone, or another one while the old one still works.
    setupPending: Boolean,
    recoveryCodesReady: Boolean,
    // An administrator can only move to another phone.
    mustKeepTwoFactor: Boolean,
});

const { setup, recoveryCodes, failed, reveal } = useTwoFactorSecrets(props);
const enableForm = useForm({});
const replaceForm = useForm({});
</script>

<template>
    <AppLayout title="2FA" description="Protect your account with an authenticator app.">
        <PagePanel id="two-factor" title="Two-factor authentication">
            <template #aside><StatusBadge :status="twoFactorEnabled ? 'On' : 'Off'" /></template>
            <template v-if="twoFactorEnabled && setupPending">
                <p>Add your other phone. The old one keeps working until you confirm. Then your recovery codes change too, and your other sessions are signed out.</p>
                <TwoFactorSetup :setup="setup" :failed="failed" :confirm-action="route('account.two-factor.replace.confirm')" :cancel-action="route('account.two-factor.replace.cancel')" @retry="reveal" />
            </template>
            <template v-else-if="twoFactorEnabled">
                <p>To sign in, you need your password and a code from your authenticator app, or a recovery code.</p>
                <SecretUnavailable v-if="failed" @retry="reveal" />
                <template v-if="recoveryCodes.length">
                    <h3>Save your recovery codes</h3>
                    <RecoveryCodes :codes="recoveryCodes" />
                </template>
                <p class="muted">Lost your recovery codes? Make new ones. The old ones stop working.</p>
                <p v-if="mustKeepTwoFactor" class="muted">Administrators cannot turn this off. You can move it to another phone.</p>
                <div class="actions actions--pair">
                    <ConfirmDialog :action="route('account.two-factor.regenerate')" title="Generate new recovery codes?" button="New codes" variant="secondary">
                        <p>Your current recovery codes stop working. Save the new ones right away: they are shown only once.</p>
                    </ConfirmDialog>
                    <form v-if="mustKeepTwoFactor" @submit.prevent="replaceForm.post(route('account.two-factor.replace'))">
                        <BaseButton variant="secondary" :processing="replaceForm.processing">Use another phone</BaseButton>
                    </form>
                    <ConfirmDialog v-else :action="route('account.two-factor.disable')" method="delete" title="Turn off two-factor authentication?" phrase="turn off" button="Turn off">
                        <p>Your password alone will be enough to sign in, and your recovery codes stop working.</p>
                    </ConfirmDialog>
                </div>
            </template>
            <TwoFactorSetup v-else-if="setupPending" :setup="setup" :failed="failed" :confirm-action="route('account.two-factor.confirm')" :cancel-action="route('account.two-factor.disable')" @retry="reveal" />
            <template v-else>
                <p class="muted">Add a second step to sign-in using an authenticator app on your phone. Turning it on signs out your other sessions.</p>
                <form @submit.prevent="enableForm.post(route('account.two-factor.enable'))">
                    <BaseButton :processing="enableForm.processing">Set up two-factor authentication</BaseButton>
                </form>
            </template>
        </PagePanel>
    </AppLayout>
</template>
