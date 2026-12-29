<script setup>
import AlertBox from '../AlertBox.vue';

// The last step of every guide in which a person signs in.
defineProps({ application: { type: Object, required: true } });
</script>

<template>
    <p>Check these three things in your app:</p>
    <ul class="scopes">
        <li>Sign in, and you land back in your app.</li>
        <li>Press Deny, and your app shows a clear message.</li>
        <li>Sign out, and your app forgets you. Aether itself stays signed in.</li>
    </ul>
    <AlertBox v-if="application.status === 'Testing'">Only you can sign in for now. When everything works, go live to let everyone with a verified Aether account sign in.</AlertBox>
    <p v-else-if="application.status === 'Live'" class="muted">Your app is live. Everyone with a verified Aether account can sign in.</p>
</template>
