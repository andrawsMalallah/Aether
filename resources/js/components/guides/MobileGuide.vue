<script setup>
import ConnectionDetails from './ConnectionDetails.vue';
import GoLive from './GoLive.vue';
import GuideSteps from './GuideSteps.vue';
import SignInCheck from './SignInCheck.vue';
import SignInPath from './SignInPath.vue';

defineProps({
    application: { type: Object, required: true },
    integration: { type: Object, required: true },
    canPublish: Boolean,
});
</script>

<template>
    <GuideSteps title="Connect your app" description="Three short steps to add “Sign in with Aether” to your phone or tablet app." :steps="['Copy your details', 'Add the button', 'Try it']">
        <template #step-1>
            <p>Your app needs these details to talk to Aether.</p>
            <ConnectionDetails :application="application" :issuer="integration.issuer" />
            <p class="muted">The return address must be a link that opens your app: a universal link on iPhone, an app link on Android. You set that link up with your own web domain. Aether cannot do it for you or check it.</p>
        </template>
        <template #step-2>
            <p>Put a “Sign in with Aether” button in your app. This is what happens when someone presses it:</p>
            <SignInPath :stops="['Your app', 'Aether opens in the phone’s browser', 'Back in your app, signed in']" />
            <p>You do not have to build this yourself. Choose a well-kept OpenID Connect library for your platform and give it the details from step 1.</p>
            <h3>Three rules that keep people safe</h3>
            <ul>
                <li>Open Aether in the phone’s own browser, never in a web view inside your app.</li>
                <li>Keep sign-in tokens in the phone’s secure storage, never in plain files or logs.</li>
                <li>Tell people apart by the ID that Aether sends (<code>iss</code> and <code>sub</code>), never by email address alone.</li>
            </ul>
        </template>
        <template #step-3><SignInCheck :application="application" /></template>
        <template #finish>
            <GoLive v-if="canPublish" class="actions__end" :application="application" />
        </template>
    </GuideSteps>
</template>
