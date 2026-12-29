<script setup>
import { computed, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import AlertBox from '../../components/AlertBox.vue';
import AppIcon from '../../components/AppIcon.vue';
import BaseButton from '../../components/BaseButton.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import PagePanel from '../../components/PagePanel.vue';
import SecretUnavailable from '../../components/SecretUnavailable.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import TextField from '../../components/TextField.vue';
import { copyText } from '../../composables/useCopy';
import { useOneTimeSecret } from '../../composables/useOneTimeSecret';
import { route } from '../../routes';

const props = defineProps({ twoFactorEnabled: Boolean, setupPending: Boolean, recoveryCodesReady: Boolean });

const page = usePage();
const { secret, failed, reveal, forget } = useOneTimeSecret(route('account.two-factor.reveal'));
const setup = computed(() => secret.value.setup);
const recoveryCodes = computed(() => secret.value.recoveryCodes ?? []);

const enableForm = useForm({});
const confirmForm = useForm({ code: '' });
const cancelSetupForm = useForm({});

function cancelSetup() {
    cancelSetupForm.delete(route('account.two-factor.disable'));
}

// Every answer from the server brings new page data, also when the same page stays open after a form.
watch(() => page.props, () => {
    if (props.recoveryCodesReady || (props.setupPending && !setup.value)) {
        reveal();
    } else if (!props.setupPending) {
        forget();
    }
}, { immediate: true, flush: 'post' });
</script>

<template>
    <AppLayout title="Security" description="Protect your account with an authenticator app." tabs="account">
        <PagePanel id="two-factor" title="Two-factor authentication">
            <template #aside><StatusBadge :status="twoFactorEnabled ? 'On' : 'Off'" /></template>
            <template v-if="twoFactorEnabled">
                <p>To sign in, you need your password and a code from your authenticator app, or a recovery code.</p>
                <SecretUnavailable v-if="failed" @retry="reveal" />
                <template v-if="recoveryCodes.length">
                    <h3>Save your recovery codes</h3>
                    <AlertBox tone="warning">Store these somewhere safe. Each code works once, and you will not see them again.</AlertBox>
                    <ul class="recovery-codes" aria-label="Recovery codes">
                        <li v-for="recoveryCode in recoveryCodes" :key="recoveryCode"><code>{{ recoveryCode }}</code></li>
                    </ul>
                </template>
                <p class="muted">Lost your recovery codes? Make new ones. The old ones stop working.</p>
                <div class="actions actions--pair">
                    <ConfirmDialog :action="route('account.two-factor.regenerate')" title="Generate new recovery codes?" button="New codes" variant="secondary">
                        <p>Your current recovery codes stop working. Save the new ones right away: they are shown only once.</p>
                    </ConfirmDialog>
                    <ConfirmDialog :action="route('account.two-factor.disable')" method="delete" title="Turn off two-factor authentication?" phrase="turn off" button="Turn off">
                        <p>Your password alone will be enough to sign in, and your recovery codes stop working.</p>
                    </ConfirmDialog>
                </div>
            </template>
            <template v-else-if="setupPending">
                <SecretUnavailable v-if="failed" @retry="reveal" />
                <template v-if="setup">
                    <p class="muted">Scan the QR code with your authenticator app, then enter the six-digit code it shows.</p>
                    <div class="two-factor-setup">
                        <!-- Fortify generates this SVG on the server; no user-supplied markup is rendered. -->
                        <div class="qr" role="img" aria-label="Authenticator setup QR code" v-html="setup.qrSvg" />
                        <div class="stack">
                            <div class="setup-key">
                                <p class="setting__name"><strong>Setup key</strong>: if you cannot scan the code</p>
                                <p class="setup-key__value">
                                    <code>{{ setup.key }}</code>
                                    <button type="button" class="icon-button" aria-label="Copy setup key" title="Copy setup key" @click="copyText(setup.key)"><AppIcon name="copy" /></button>
                                </p>
                            </div>
                            <form class="stack" @submit.prevent="confirmForm.post(route('account.two-factor.confirm'), { onFinish: () => confirmForm.reset() })">
                                <TextField v-model="confirmForm.code" class="code-input" name="code" label="Authenticator code" type="password" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required :error="confirmForm.errors.code" />
                                <div class="actions actions--pair">
                                    <BaseButton :processing="confirmForm.processing">Confirm setup</BaseButton>
                                    <BaseButton type="button" variant="secondary" :processing="cancelSetupForm.processing" @click="cancelSetup">Cancel</BaseButton>
                                </div>
                            </form>
                        </div>
                    </div>
                </template>
                <!-- Setup can also be cancelled when its details could not be loaded. -->
                <BaseButton v-else type="button" variant="secondary" :processing="cancelSetupForm.processing" @click="cancelSetup">Cancel</BaseButton>
            </template>
            <template v-else>
                <p class="muted">Add a second step to sign-in using an authenticator app on your phone.</p>
                <form @submit.prevent="enableForm.post(route('account.two-factor.enable'))">
                    <BaseButton :processing="enableForm.processing">Set up two-factor authentication</BaseButton>
                </form>
            </template>
        </PagePanel>
    </AppLayout>
</template>
