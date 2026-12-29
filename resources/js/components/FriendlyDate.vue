<script setup>
import { computed } from 'vue';
import { completeDate, friendlyDate } from '../composables/friendlyDate';

const props = defineProps({
    value: { type: String, required: true },
    // Inside a sentence "today" keeps its small first letter.
    inline: Boolean,
});

const text = computed(() => {
    const date = friendlyDate(props.value);

    return props.inline ? date : date.charAt(0).toUpperCase() + date.slice(1);
});
</script>

<template>
    <time :datetime="value" :title="completeDate(value)">{{ text }}</time>
</template>
