<script setup>
import { defineAsyncComponent } from 'vue';
import AlertBox from '../AlertBox.vue';
import ConnectionDetails from './ConnectionDetails.vue';
import GoLive from './GoLive.vue';
import GuideSteps from './GuideSteps.vue';
import SignInCheck from './SignInCheck.vue';
import SignInPath from './SignInPath.vue';

// For Web applications (with a secret) and Browser applications (without one).
defineProps({
    application: { type: Object, required: true },
    integration: { type: Object, required: true },
    examples: { type: Object, required: true },
    canRegenerate: Boolean,
    canPublish: Boolean,
});

// The examples are long, so only the one that is shown is downloaded.
const LaravelExample = defineAsyncComponent(() => import('./LaravelExample.vue'));
const VueExample = defineAsyncComponent(() => import('./VueExample.vue'));
</script>

<template>
    <GuideSteps title="Connect your app" description="Three short steps to add “Sign in with Aether”." :steps="['Copy your details', 'Add the button', 'Try it']">
        <template #step-1>
            <p>Your app needs these details to talk to Aether.</p>
            <ConnectionDetails :application="application" :issuer="integration.issuer" :can-regenerate="canRegenerate" />
            <p class="muted">Use the return address exactly as it is written here. Even one extra slash stops the sign-in.</p>
            <AlertBox v-if="!application.confidential" tone="warning">Before you start, ask the Aether operator to allow your app’s web address, such as <code>http://localhost:5173</code>. Saving a return address or going live does not do this for you.</AlertBox>
        </template>
        <template #step-2>
            <p>Put a “Sign in with Aether” button in your app. This is what happens when someone presses it:</p>
            <SignInPath :stops="['Your app', 'Aether checks who they are', 'Back in your app, signed in']" />
            <p>You do not have to build this yourself. A ready-made library does the hard part.</p>
            <LaravelExample v-if="application.confidential" :application="application" :integration="integration" :examples="examples" />
            <VueExample v-else :application="application" :integration="integration" :examples="examples" />
            <p><strong>Using something else?</strong> Choose any well-kept OpenID Connect library and give it the details from step 1.</p>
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
