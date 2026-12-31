<script setup>
// What suspending or restoring an account does. The user list and the user's page both ask this question.
defineProps({ restore: Boolean });
</script>

<template>
    <template v-if="restore">
        <p>This person can sign in again, and the apps they registered work as before. Old sessions and app access stay ended.</p>
        <p>Aether emails them about it.</p>
    </template>
    <template v-else>
        <p>This person is signed out and cannot sign in. Their connected apps lose access, and apps they registered stop working for everyone.</p>
        <p>Aether emails them about it. You can restore the account later.</p>
    </template>
</template>
