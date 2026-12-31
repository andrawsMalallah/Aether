<script setup>
import FactItem from '../FactItem.vue';

// The exact requests a Machine application sends, one sentence per rule.
</script>

<template>
    <dl class="rules">
        <FactItem label="Get a token">POST a form to the token address with <code>grant_type=client_credentials</code>, <code>client_id</code>, <code>client_secret</code> and <code>scope</code>.</FactItem>
        <FactItem label="Call the API">Send <code>Authorization: Bearer YOUR_ACCESS_TOKEN</code> over HTTPS.</FactItem>
        <FactItem label="When it expires">Ask for a new token. There is no refresh token or ID token, because nobody signs in.</FactItem>
        <FactItem label="Revoke a token">POST a form to the revoke address with <code>client_id</code>, <code>client_secret</code> and <code>token</code>.</FactItem>
        <FactItem label="Later changes">After a new secret, the old one works for 24 hours, unless you stop it at once. Suspension, deletion and stopping a secret end all current tokens right away.</FactItem>
    </dl>
</template>
