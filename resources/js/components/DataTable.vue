<script setup>
// A table in a card. Narrow rows stack, so cells carry their column name in data-label.
defineProps({ label: { type: String, required: true }, columns: { type: Array, required: true } });
</script>

<template>
    <div class="table-card">
        <table class="table">
            <caption class="visually-hidden">{{ label }}</caption>
            <thead>
                <tr>
                    <th v-for="column in columns" :key="column" scope="col">{{ column }}</th>
                </tr>
            </thead>
            <tbody>
                <slot />
            </tbody>
        </table>
    </div>
</template>
