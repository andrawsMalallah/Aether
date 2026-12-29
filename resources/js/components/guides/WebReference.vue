<script setup>
import FactItem from '../FactItem.vue';
import SettingRow from '../SettingRow.vue';

// What an OpenID Connect library for a Web or Browser application must do, one sentence per rule.
defineProps({
    application: { type: Object, required: true },
    integration: { type: Object, required: true },
});
</script>

<template>
    <p class="muted">A good library does all of this. Use the list to check its settings.</p>
    <SettingRow name="Discovery URL" hint="your library reads every other address from here" :value="`${integration.issuer}/.well-known/openid-configuration`" />
    <dl class="rules">
        <FactItem label="Sign-in">Authorization code with PKCE (<code>S256</code>). Use a new <code>state</code>, <code>nonce</code> and <code>code_verifier</code> each time, once only.</FactItem>
        <FactItem v-if="application.confidential" label="Code exchange">From your server, with the client ID and secret in the header or form, never in the URL.</FactItem>
        <FactItem v-else label="Code exchange">From the browser with <code>client_id</code> only: no secret, no cookies. Then remove the code from the address bar.</FactItem>
        <FactItem label="ID token">Check the <code>RS256</code> signature, <code>iss</code>, <code>aud</code>, <code>azp</code>, expiry and <code>nonce</code>. UserInfo must have the same <code>sub</code>.</FactItem>
        <FactItem v-if="application.confidential" label="Session">Start a new session ID after sign-in. Encrypt any tokens you keep, and never log them.</FactItem>
        <FactItem v-else label="Your own API">It must check the access token itself. Never trust what the browser says about who is signed in.</FactItem>
        <FactItem label="Refresh">One at a time. Save both new tokens together and never reuse an old refresh token.</FactItem>
        <FactItem label="Sign-out">Clear your app’s session and revoke its tokens. Clear the session even if revoking fails.</FactItem>
        <FactItem label="Later changes">A new return address cancels sign-ins in progress. Fewer scopes can mean signing in again.</FactItem>
    </dl>
    <p>Full rules: <a href="https://openid.net/specs/openid-connect-core-1_0.html">OpenID Connect</a> and <a href="https://www.rfc-editor.org/rfc/rfc7636">PKCE</a>.</p>
</template>
