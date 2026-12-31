<script setup>
import ExternalLink from '../ExternalLink.vue';
import GoLive from './GoLive.vue';
import GuideSteps from './GuideSteps.vue';
import KeysStep from './KeysStep.vue';
import SignInCheck from './SignInCheck.vue';

defineProps({
    application: { type: Object, required: true },
    integration: { type: Object, required: true },
    canPublish: Boolean,
});
</script>

<template>
    <GuideSteps title="Connect your app" description="Three short steps to add “Sign in with Aether” to your phone or desktop app." :steps="['Copy your keys', 'Add the button', 'Try it']">
        <template #step-1>
            <KeysStep>Your app needs these details to talk to Aether.</KeysStep>
            <p class="muted">On a phone, the return address must be a link that opens your app: a universal link on iPhone, an app link on Android. You set that link up with your own web domain. Aether cannot do it for you or check it.</p>
            <p class="muted">On a computer, your app waits for the answer itself: it listens on a free port of <code>127.0.0.1</code> while the person signs in. The port may differ each time, the rest of the address may not. Aether asks the person every time, because other programs can listen there too.</p>
        </template>
        <template #step-2>
            <p>Add a “Sign in with Aether” button to your app. A ready-made OpenID Connect library does the hard part, for example <ExternalLink href="https://appauth.io/">AppAuth</ExternalLink> for Android and iPhone. Its setup guide shows how to use an <code>https://</code> return link.</p>
            <p>Give it these from the Keys tab: the Discovery URL or the issuer, the client ID, the return address and the scopes. There is no client secret.</p>
            <p>Turn on PKCE (<code>S256</code>). Aether refuses a sign-in without it.</p>
            <h3>Three rules that keep people safe</h3>
            <ul>
                <li>Open Aether in the person’s own browser, never in a web view inside your app.</li>
                <li>Keep sign-in tokens in the secure storage of the phone or computer, never in plain files or logs.</li>
                <li>Tell people apart by the ID that Aether sends (<code>iss</code> and <code>sub</code>), never by email address alone.</li>
            </ul>
        </template>
        <template #step-3><SignInCheck :application="application" /></template>
        <template #finish>
            <GoLive v-if="canPublish" class="actions__end" :application="application" />
        </template>
    </GuideSteps>
</template>
