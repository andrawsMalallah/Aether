<script setup>
import { defineAsyncComponent } from 'vue';
import ExternalLink from '../ExternalLink.vue';
import GoLive from './GoLive.vue';
import GuideSteps from './GuideSteps.vue';
import KeysStep from './KeysStep.vue';
import SignInCheck from './SignInCheck.vue';

// For Web applications (with a secret) and Browser applications (without one).
defineProps({
    application: { type: Object, required: true },
    integration: { type: Object, required: true },
    // Null unless this is a Browser app.
    examples: { type: Object, default: null },
    canPublish: Boolean,
});

// The example is long and only Browser applications show it.
const VueExample = defineAsyncComponent(() => import('./VueExample.vue'));
</script>

<template>
    <GuideSteps title="Connect your app" description="Three short steps to add “Sign in with Aether”." :steps="['Copy your keys', 'Add the button', 'Try it']">
        <template #step-1>
            <KeysStep>Your app needs these details to talk to Aether.</KeysStep>
            <p class="muted">Use the return address exactly as it is written on that tab. Even one extra slash stops the sign-in.</p>
            <p v-if="!application.confidential" class="muted">Your app can connect from the web addresses of its return addresses. If it also runs somewhere else, such as your own computer while you build, add a return address for that with Edit on My apps. Another port counts as another address.</p>
        </template>
        <template #step-2>
            <p>Add a “Sign in with Aether” button to your app. A ready-made OpenID Connect library does the hard part, for example:</p>
            <ul v-if="application.confidential">
                <li>Laravel: Socialite with <ExternalLink href="https://github.com/SocialiteProviders/OpenID-Connect">socialiteproviders/openidconnect</ExternalLink>. Its <code>base_url</code> is the issuer.</li>
                <li>Node.js: <ExternalLink href="https://github.com/panva/openid-client">openid-client</ExternalLink></li>
                <li>PHP: <ExternalLink href="https://github.com/jumbojett/OpenID-Connect-PHP">jumbojett/openid-connect-php</ExternalLink></li>
                <li>Python: <ExternalLink href="https://docs.authlib.org/">Authlib</ExternalLink></li>
            </ul>
            <ul v-else>
                <li>Any browser framework: <ExternalLink href="https://github.com/panva/openid-client">openid-client</ExternalLink></li>
            </ul>
            <p>Give it these from the Keys tab: the Discovery URL or the issuer, the client ID, {{ application.confidential ? 'the client secret, ' : '' }}the return address and the scopes.</p>
            <p>Turn on PKCE (<code>S256</code>). Aether refuses a sign-in without it, and not every library turns it on by itself.</p>
            <VueExample v-if="examples" :application="application" :integration="integration" :examples="examples" />
            <h3>Two rules that keep people safe</h3>
            <ul>
                <li v-if="application.confidential">Keep the client secret on your server. Never put it in browser code or shared code.</li>
                <li v-else>Keep sign-in tokens in memory only. Never save them in the browser’s storage.</li>
                <li>Tell people apart by the ID that Aether sends (<code>iss</code> and <code>sub</code>), never by email address alone.</li>
            </ul>
        </template>
        <template #step-3><SignInCheck :application="application" /></template>
        <template #finish>
            <GoLive v-if="canPublish" class="actions__end" :application="application" />
        </template>
    </GuideSteps>
</template>
