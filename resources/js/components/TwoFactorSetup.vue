<script setup>
import { useForm } from '@inertiajs/vue3';
import BaseButton from './BaseButton.vue';
import CopyButton from './CopyButton.vue';
import SecretUnavailable from './SecretUnavailable.vue';
import TextField from './TextField.vue';

// Adds an authenticator app: the first one, or another phone.
const props = defineProps({
    // The QR code and key, once they have been fetched.
    setup: { type: Object, default: null },
    failed: Boolean,
    confirmAction: { type: String, required: true },
    cancelAction: { type: String, required: true },
});
defineEmits(['retry']);

const confirmForm = useForm({ code: '' });
const cancelForm = useForm({});

function cancel() {
    cancelForm.delete(props.cancelAction);
}
</script>

<template>
    <SecretUnavailable v-if="failed" @retry="$emit('retry')" />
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
                        <CopyButton :value="setup.key" label="Copy setup key" />
                    </p>
                </div>
                <form class="stack" @submit.prevent="confirmForm.post(confirmAction, { onFinish: () => confirmForm.reset() })">
                    <TextField v-model="confirmForm.code" class="code-input" name="code" label="Authenticator code" type="password" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required :error="confirmForm.errors.code" />
                    <div class="actions actions--pair">
                        <BaseButton :processing="confirmForm.processing">Confirm setup</BaseButton>
                        <BaseButton type="button" variant="secondary" :processing="cancelForm.processing" @click="cancel">Cancel</BaseButton>
                    </div>
                </form>
            </div>
        </div>
    </template>
    <!-- Setup can also be cancelled when its details could not be loaded. -->
    <BaseButton v-else type="button" variant="secondary" :processing="cancelForm.processing" @click="cancel">Cancel</BaseButton>
</template>
