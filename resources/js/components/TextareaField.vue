<script setup>
import { computed } from 'vue';
import { firstMessage } from '../composables/fieldError';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    name: { type: String, required: true },
    label: { type: String, required: true },
    help: { type: String, default: null },
    error: { type: [String, Array], default: null },
});
const value = defineModel({ type: String, default: '' });
const message = computed(() => firstMessage(props.error));
</script>

<template>
    <div class="field">
        <label :for="name">{{ label }}</label>
        <textarea :id="name" v-model="value" :name="name" v-bind="$attrs"
            :aria-describedby="message || help ? `${name}-help` : undefined" :aria-invalid="message ? 'true' : 'false'" />
        <p v-if="message" :id="`${name}-help`" class="field__error" role="alert">{{ message }}</p>
        <p v-else-if="help" :id="`${name}-help`" class="field__help">{{ help }}</p>
    </div>
</template>
