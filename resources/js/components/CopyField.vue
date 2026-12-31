<script setup>
import CopyButton from './CopyButton.vue';

// A read-only value with a copy button.
defineProps({ id: { type: String, required: true }, label: { type: String, required: true }, value: { type: String, required: true } });
</script>

<template>
    <div class="copy-field">
        <div class="field">
            <label :for="id">{{ label }}</label>
            <input :id="id" type="text" :value="value" readonly autocomplete="off" spellcheck="false">
        </div>
        <CopyButton :value="value" :label="`Copy ${label.toLowerCase()}`" />
    </div>
</template>
