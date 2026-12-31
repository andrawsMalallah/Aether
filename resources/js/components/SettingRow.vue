<script setup>
import CopyButton from './CopyButton.vue';

// One named value to copy into another app. Slots: default (text in place of a value) and "action".
defineProps({
    name: { type: String, required: true },
    // A few plain words about what the value is for.
    hint: { type: String, default: null },
    value: { type: String, default: null },
});
</script>

<template>
    <div class="setting">
        <div class="setting__main">
            <p class="setting__name"><strong>{{ name }}</strong><template v-if="hint">: {{ hint }}</template></p>
            <p><code v-if="value">{{ value }}</code><slot v-else /></p>
        </div>
        <slot name="action">
            <CopyButton v-if="value" :value="value" :label="`Copy ${name}`" />
        </slot>
    </div>
</template>
