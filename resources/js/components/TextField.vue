<script setup>
import { computed, onMounted, ref } from 'vue';
import { firstMessage } from '../utils/fieldError';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    name: { type: String, required: true },
    label: { type: String, required: true },
    type: { type: String, default: 'text' },
    help: { type: String, default: null },
    // Needed only when two forms on a page use the same field name.
    id: { type: String, default: null },
    error: { type: [String, Array], default: null },
    autofocus: Boolean,
});
const value = defineModel({ type: String, default: '' });

const input = ref(null);
const fieldId = computed(() => props.id ?? props.name);
const message = computed(() => firstMessage(props.error));

// The autofocus attribute works only while a document loads, not when moving between pages.
onMounted(() => props.autofocus && input.value.focus());
</script>

<template>
    <div class="field">
        <label :for="fieldId">{{ label }}</label>
        <div class="field__control">
            <input :id="fieldId" ref="input" v-model="value" :name="name" :type="type" v-bind="$attrs"
                :aria-describedby="message || help ? `${fieldId}-help` : undefined" :aria-invalid="message ? 'true' : 'false'">
            <slot name="button" />
        </div>
        <p v-if="message" :id="`${fieldId}-help`" class="field__error" role="alert">{{ message }}</p>
        <p v-else-if="help" :id="`${fieldId}-help`" class="field__help">{{ help }}</p>
    </div>
</template>
