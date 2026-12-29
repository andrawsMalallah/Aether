<script setup>
defineProps({ name: { type: String, required: true } });

const shapes = {
    check: 'm3.5 8.5 3 3 6-7',
    alert: 'M8 3.5v5.5M8 12.5v.01',
    close: 'm4 4 8 8M12 4l-8 8',
    down: 'm4 6 4 4 4-4',
    copy: 'M6.5 5.5h7v8h-7zM10 2.5H2.5v8',
};
</script>

<template>
    <svg class="icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
        <path :d="shapes[name]" />
    </svg>
</template>
