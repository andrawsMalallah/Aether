<script setup>
defineProps({ label: { type: String, required: true } });
</script>

<template>
    <div>
        <dt>{{ label }}</dt>
        <dd><slot /></dd>
    </div>
</template>
