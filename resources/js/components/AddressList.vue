<script setup>
import { nextTick, ref, watch } from 'vue';
import AppIcon from './AppIcon.vue';
import BaseButton from './BaseButton.vue';
import { firstMessage } from '../utils/fieldError';

// Return addresses, one field each. The form and the server keep them as one text, an address per line.
const props = defineProps({
    help: { type: String, required: true },
    // The form's errors. The server names a wrong address by its position, such as "redirect_uris.0".
    errors: { type: Object, required: true },
});
const addresses = defineModel({ type: String, default: '' });

const MAXIMUM = 10;
let lastKey = 0;
const row = (value) => ({ key: ++lastKey, value, error: null });
const rows = ref((addresses.value || '').split('\n').map(row));

const fieldId = (index) => index === 0 ? 'redirect_urls' : `redirect_urls_${index + 1}`;

watch(rows, () => {
    addresses.value = rows.value.map(({ value }) => value.trim()).filter(Boolean).join('\n');
}, { deep: true });

// A message stays with its own field, also when a field above it is removed.
watch(() => ({ ...props.errors }), (errors) => {
    let position = 0;

    for (const entry of rows.value) {
        entry.error = entry.value.trim() === '' ? null : firstMessage(errors[`redirect_uris.${position++}`]);
    }
}, { immediate: true });

async function focus(index) {
    await nextTick();
    document.getElementById(fieldId(index)).focus();
}

function add() {
    rows.value.push(row(''));
    focus(rows.value.length - 1);
}

function remove(index) {
    rows.value.splice(index, 1);
    focus(Math.max(index - 1, 0));
}
</script>

<template>
    <fieldset class="fieldset field address-list" aria-describedby="redirect_urls-help">
        <legend>Return addresses (callback URLs)</legend>
        <p id="redirect_urls-help" class="field__help">{{ help }}</p>
        <div v-for="(entry, index) in rows" :key="entry.key">
            <div class="address-list__row">
                <input :id="fieldId(index)" v-model="entry.value" :name="fieldId(index)" type="text" inputmode="url" autocomplete="off" autocapitalize="off" spellcheck="false"
                    maxlength="2048" :required="rows.length === 1" placeholder="https://your-app.example/callback" :aria-label="`Return address ${index + 1}`"
                    :aria-invalid="entry.error ? 'true' : 'false'" :aria-describedby="entry.error ? `${fieldId(index)}-error` : undefined">
                <button v-if="rows.length > 1" type="button" class="icon-button tooltip-anchor" :aria-label="`Remove return address ${index + 1}`" @click="remove(index)">
                    <AppIcon name="close" /><span class="tooltip" aria-hidden="true">Remove</span>
                </button>
            </div>
            <p v-if="entry.error" :id="`${fieldId(index)}-error`" class="field__error" role="alert">{{ entry.error }}</p>
        </div>
        <p v-if="errors.redirect_uris || errors.redirect_urls" class="field__error" role="alert">{{ firstMessage(errors.redirect_uris ?? errors.redirect_urls) }}</p>
        <BaseButton v-if="rows.length < MAXIMUM" type="button" variant="secondary" class="address-list__add" @click="add">
            <AppIcon name="plus" />Add another address
        </BaseButton>
    </fieldset>
</template>
