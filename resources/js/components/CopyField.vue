<script setup>
import BaseButton from './BaseButton.vue';
import { copyText } from '../composables/useCopy';

// A read-only value with a copy button.
defineProps({ id: { type: String, required: true }, label: { type: String, required: true }, value: { type: String, required: true } });
</script>

<template>
    <div class="copy-field">
        <div class="field">
            <label :for="id">{{ label }}</label>
            <input :id="id" type="text" :value="value" readonly autocomplete="off" spellcheck="false">
        </div>
        <BaseButton type="button" variant="secondary" :aria-label="`Copy ${label.toLowerCase()}`" @click="copyText(value)">Copy</BaseButton>
    </div>
</template>
