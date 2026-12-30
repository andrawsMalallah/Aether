<script setup>
import ExternalLink from '../ExternalLink.vue';
import FactItem from '../FactItem.vue';

// What an OpenID Connect library for a Mobile application must do, one sentence per rule.
</script>

<template>
    <p class="muted">A good library does all of this. Use the list to check its settings.</p>
    <dl class="rules">
        <FactItem label="Return address">An exact <code>https://</code> link. Custom schemes such as <code>myapp://</code> do not work.</FactItem>
        <FactItem label="Sign-in">Authorization code with PKCE (<code>S256</code>). Use a new <code>state</code>, <code>nonce</code> and <code>code_verifier</code> each time, once only.</FactItem>
        <FactItem label="Code exchange">From the app with <code>client_id</code> only, without a secret.</FactItem>
        <FactItem label="ID token">Check the <code>RS256</code> signature, <code>iss</code>, <code>aud</code>, expiry and <code>nonce</code>. UserInfo must have the same <code>sub</code>.</FactItem>
        <FactItem label="Your own API">It must check the access token itself. Never trust what the app says about who is signed in.</FactItem>
        <FactItem label="Refresh">One at a time. Save both new tokens together and never reuse an old refresh token.</FactItem>
        <FactItem label="Sign-out">Revoke the tokens and clear them from the phone, even if revoking fails.</FactItem>
        <FactItem label="Later changes">A new return address cancels sign-ins in progress. Fewer scopes can mean signing in again.</FactItem>
    </dl>
    <p>Full rules: <ExternalLink href="https://www.rfc-editor.org/rfc/rfc8252">OAuth 2.0 for Native Apps</ExternalLink>.</p>
</template>
