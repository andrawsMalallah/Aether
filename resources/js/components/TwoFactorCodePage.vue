<script setup>
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AuthLayout from '../layouts/AuthLayout.vue';
import BaseButton from './BaseButton.vue';
import TextField from './TextField.vue';

// Asks for a two-factor code, or a recovery code instead. The slot holds the way out of the page.
const props = defineProps({
    title: { type: String, required: true },
    // Said before the instructions, when it is not obvious why a code is needed.
    reason: { type: String, default: null },
    action: { type: String, required: true },
});

const codeForm = useForm({ code: '' });
const recoveryForm = useForm({ recovery_code: '' });

const usingRecoveryCode = ref(false);
const description = computed(() => [
    ...(props.reason ? [props.reason] : []),
    usingRecoveryCode.value ? 'Enter one of the recovery codes you saved.' : 'Enter the six-digit code from your authenticator app.',
].join(' '));

function verify(form) {
    form.post(props.action, { onError: () => form.reset() });
}
</script>

<template>
    <AuthLayout :title="title" :description="description">
        <!-- The keys make each swap mount a new field, so autofocus moves the cursor into it. -->
        <form v-if="usingRecoveryCode" key="recovery" @submit.prevent="verify(recoveryForm)">
            <TextField v-model="recoveryForm.recovery_code" name="recovery_code" label="Recovery code" type="password" autocomplete="off" required autofocus :error="recoveryForm.errors.recovery_code" />
            <BaseButton class="button--full" :processing="recoveryForm.processing">Verify</BaseButton>
        </form>
        <form v-else key="code" @submit.prevent="verify(codeForm)">
            <TextField v-model="codeForm.code" name="code" label="Authenticator code" type="password" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required autofocus :error="codeForm.errors.code" />
            <BaseButton class="button--full" :processing="codeForm.processing">Verify</BaseButton>
        </form>
        <p>
            <button type="button" class="link-button" @click="usingRecoveryCode = !usingRecoveryCode">
                {{ usingRecoveryCode ? 'Use your authenticator app' : 'Lost your phone? Use a recovery code' }}
            </button>
        </p>
        <p><slot /></p>
    </AuthLayout>
</template>
