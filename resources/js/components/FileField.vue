<script setup>
import { computed } from 'vue';
import { firstMessage } from '../utils/fieldError';

const props = defineProps({
    name: { type: String, required: true },
    label: { type: String, required: true },
    accept: { type: String, required: true },
    error: { type: [String, Array], default: null },
});
const file = defineModel({ type: File, default: null });
const message = computed(() => firstMessage(props.error));
</script>

<template>
    <div class="field">
        <label :for="name">{{ label }}</label>
        <input :id="name" :name="name" type="file" :accept="accept" :aria-describedby="message ? `${name}-help` : null" :aria-invalid="message ? 'true' : 'false'"
            @change="file = $event.target.files[0] ?? null">
        <p v-if="message" :id="`${name}-help`" class="field__error" role="alert">{{ message }}</p>
    </div>
</template>
