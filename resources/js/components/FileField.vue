<script setup>
import { computed } from 'vue';
import { firstMessage } from '../composables/fieldError';

const props = defineProps({
    name: { type: String, required: true },
    label: { type: String, required: true },
    accept: { type: String, required: true },
    help: { type: String, default: null },
    error: { type: [String, Array], default: null },
});
const file = defineModel({ type: File, default: null });
const message = computed(() => firstMessage(props.error));
const note = computed(() => message.value ?? props.help);
</script>

<template>
    <div class="field">
        <label :for="name">{{ label }}</label>
        <input :id="name" :name="name" type="file" :accept="accept" :aria-describedby="note ? `${name}-help` : null" :aria-invalid="message ? 'true' : 'false'"
            @change="file = $event.target.files[0] ?? null">
        <p v-if="note" :id="`${name}-help`" :class="message ? 'field__error' : 'field__help'" :role="message ? 'alert' : null">{{ note }}</p>
    </div>
</template>
