<script setup>
import AlertBox from '../AlertBox.vue';
import OperatorContact from '../OperatorContact.vue';
import SettingRow from '../SettingRow.vue';
import GuideSteps from './GuideSteps.vue';
import KeysStep from './KeysStep.vue';
import SignInPath from './SignInPath.vue';

defineProps({
    application: { type: Object, required: true },
    integration: { type: Object, required: true },
});
</script>

<template>
    <GuideSteps title="Connect your service" description="For a server or background job that works on its own. Nobody signs in, so there is no button to add." :steps="['Copy your keys', 'Get approval', 'Call the API']">
        <template #step-1>
            <KeysStep>Your service uses these details to prove who it is.</KeysStep>
        </template>
        <template #step-2>
            <p>An administrator decides what your service may do. Send <OperatorContact /> your client ID and say which API you need.</p>
            <h3>Approved API permissions</h3>
            <ul v-if="Object.keys(application.scopes).length" class="scopes">
                <li v-for="(label, scope) in application.scopes" :key="scope">{{ label }}&nbsp;<code>{{ scope }}</code></li>
            </ul>
            <p v-else class="muted">No permissions approved yet.</p>
            <AlertBox v-if="application.status === 'testing'">Your service cannot get a token until an administrator approves it.</AlertBox>
            <p class="muted">The API itself must also accept your service. The people who run that API give you its address and tell you whether it does.</p>
        </template>
        <template #step-3>
            <p>Your service asks Aether for a temporary token, then shows that token to the API:</p>
            <SignInPath :stops="['Your service', 'Aether gives it a token', 'The API answers']" />
            <div class="settings">
                <SettingRow name="Token address" hint="where your service asks for a token" :value="integration.token_endpoint" />
            </div>
            <h3>One rule that keeps your API safe</h3>
            <p>Keep the client secret and tokens on your server. Never put them in browser code, web addresses, logs or shared code.</p>
            <p class="muted">Using something else? The rules on the Advanced tab list the exact fields to send.</p>
        </template>
    </GuideSteps>
</template>
