<script setup>
import { computed } from 'vue';
import AppIcon from './AppIcon.vue';
import { firstMessage } from '../composables/fieldError';

const props = defineProps({
    name: { type: String, required: true },
    label: { type: String, required: true },
    // Submitted value => visible label.
    options: { type: Object, required: true },
    placeholder: { type: String, default: 'All' },
    help: { type: String, default: null },
    error: { type: [String, Array], default: null },
});
const value = defineModel({ type: String, default: '' });
const message = computed(() => firstMessage(props.error));
</script>

<template>
    <div class="field">
        <label :for="name">{{ label }}</label>
        <div class="field__select">
            <select :id="name" v-model="value" :name="name" :aria-invalid="message ? 'true' : 'false'" :aria-describedby="message || help ? `${name}-help` : undefined">
                <option value="">{{ placeholder }}</option>
                <option v-for="(optionLabel, optionValue) in options" :key="optionValue" :value="optionValue">{{ optionLabel }}</option>
            </select>
            <AppIcon name="down" />
        </div>
        <p v-if="message" :id="`${name}-help`" class="field__error" role="alert">{{ message }}</p>
        <p v-else-if="help" :id="`${name}-help`" class="field__help">{{ help }}</p>
    </div>
</template>
