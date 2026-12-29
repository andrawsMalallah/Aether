<script setup>
defineOptions({ inheritAttrs: false });
defineProps({ name: { type: String, required: true }, value: { type: String, default: '1' } });

// A single yes/no box holds true or false; boxes that share a list each add their value to it.
const checked = defineModel({ type: [Boolean, Array], default: false });
</script>

<template>
    <label class="checkbox">
        <input v-model="checked" type="checkbox" :name="name" :value="value" v-bind="$attrs">
        <span><slot /></span>
    </label>
</template>
