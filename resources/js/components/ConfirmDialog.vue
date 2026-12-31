<script setup>
import { computed, nextTick, ref, useId } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppIcon from './AppIcon.vue';
import BaseButton from './BaseButton.vue';
import TextField from './TextField.vue';
import { firstMessage } from '../utils/fieldError';

/*
 * An action that asks first, in a dialog. With "phrase" that text must be typed: use it for actions
 * that are hard to undo or affect other people. The question prevents accidents only; the server
 * still checks the permission and the password.
 */
const props = defineProps({
    title: { type: String, required: true },
    button: { type: String, required: true },
    // A fuller name for the opening button, for screen readers, where many of them read the same.
    label: { type: String, default: null },
    // Without an address the page sends its own form when "confirm" is emitted.
    action: { type: String, default: null },
    method: { type: String, default: 'post' },
    // Extra values to send with the confirmation.
    data: { type: Object, default: () => ({}) },
    phrase: { type: String, default: null },
    variant: { type: String, default: 'danger' },
    processing: Boolean,
    // Opens from an icon button instead; "button" then names it in the tooltip, and "label" is required.
    icon: { type: String, default: null },
    // The action is not possible: the dialog only says why, and its one button closes it.
    notice: Boolean,
});
const emit = defineEmits(['confirm']);

const form = useForm({ confirm: true }).transform(() => ({ ...props.data, confirm: true }));
const dialog = ref(null);
const open = ref(false);
const typed = ref('');
const titleId = useId();
const fieldId = useId();

// The page shows repeated spaces as one, so they cannot be expected here either.
const withoutExtraSpaces = (text) => text.trim().replace(/\s+/g, ' ');
const phraseToType = computed(() => props.phrase && withoutExtraSpaces(props.phrase));
const allowed = computed(() => !phraseToType.value || withoutExtraSpaces(typed.value) === phraseToType.value);

async function show() {
    typed.value = '';
    form.clearErrors();
    open.value = true;
    // The browser focuses the first field or button, so they have to be there before it opens.
    await nextTick();
    dialog.value.showModal();
}

function close() {
    dialog.value?.close();
}

function submit() {
    if (!allowed.value || form.processing) {
        return;
    }

    if (!props.action) {
        close();
        emit('confirm');

        return;
    }

    form.submit(props.method, props.action, {
        onSuccess: close,
        // Other errors appear on the page or in a toast, which an open dialog would cover.
        onError: (errors) => !errors.confirm && close(),
    });
}
</script>

<template>
    <div>
        <button v-if="icon" type="button" :class="['icon-button', 'tooltip-anchor', { 'icon-button--danger': variant === 'danger' }]" aria-haspopup="dialog" :aria-label="label" @click="show">
            <AppIcon :name="icon" /><span class="tooltip" aria-hidden="true">{{ button }}</span>
        </button>
        <BaseButton v-else type="button" :variant="variant" :processing="processing" aria-haspopup="dialog" :aria-label="label" @click="show">{{ button }}</BaseButton>
        <!-- The browser keeps focus inside, closes on Escape and returns focus to the button. -->
        <dialog ref="dialog" class="dialog" :aria-labelledby="titleId" @close="open = false" @pointerdown.self="close">
            <form v-if="open" class="dialog__body stack" @submit.prevent="submit">
                <h2 :id="titleId" class="breakable">{{ title }}</h2>
                <slot />
                <TextField v-if="phraseToType" :id="fieldId" v-model="typed" name="confirm" :label="`Type “${phraseToType}” to confirm`" autocomplete="off" autocapitalize="off" spellcheck="false" :error="form.errors.confirm" />
                <p v-else-if="form.errors.confirm" class="field__error" role="alert">{{ firstMessage(form.errors.confirm) }}</p>
                <div class="actions dialog__actions">
                    <BaseButton type="button" variant="secondary" @click="close">{{ notice ? 'Close' : 'Cancel' }}</BaseButton>
                    <BaseButton v-if="!notice" :variant="variant" :processing="form.processing" :disabled="!allowed || form.processing">{{ button }}</BaseButton>
                </div>
            </form>
        </dialog>
    </div>
</template>
