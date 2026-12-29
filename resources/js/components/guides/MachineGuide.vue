<script setup>
import { defineAsyncComponent } from 'vue';
import AlertBox from '../AlertBox.vue';
import SettingRow from '../SettingRow.vue';
import ConnectionDetails from './ConnectionDetails.vue';
import GuideSteps from './GuideSteps.vue';
import SignInPath from './SignInPath.vue';

defineProps({
    application: { type: Object, required: true },
    integration: { type: Object, required: true },
    examples: { type: Object, required: true },
    canRegenerate: Boolean,
});

// The example is long and only this kind of application shows it.
const MachineExample = defineAsyncComponent(() => import('./MachineExample.vue'));
</script>

<template>
    <GuideSteps title="Connect your service" description="For a server or background job that works on its own. Nobody signs in, so there is no button to add." :steps="['Copy your details', 'Get approval', 'Call the API']">
        <template #step-1>
            <p>Your service uses these details to prove who it is.</p>
            <ConnectionDetails :application="application" :issuer="integration.issuer" :can-regenerate="canRegenerate" />
        </template>
        <template #step-2>
            <p>An administrator decides what your service may do. Send the Aether operator your client ID and say which API you need.</p>
            <h3>Approved API permissions</h3>
            <ul v-if="Object.keys(application.scopes).length" class="scopes">
                <li v-for="(label, scope) in application.scopes" :key="scope">{{ label }}&nbsp;<code>{{ scope }}</code></li>
            </ul>
            <p v-else class="muted">No permissions approved yet.</p>
            <AlertBox v-if="application.status === 'Testing'">Your service cannot get a token until an administrator approves it.</AlertBox>
            <p class="muted">The API itself must also accept your service. Ask the people who run that API.</p>
        </template>
        <template #step-3>
            <p>Your service asks Aether for a temporary token, then shows that token to the API:</p>
            <SignInPath :stops="['Your service', 'Aether gives it a token', 'The API answers']" />
            <div class="settings">
                <SettingRow name="Token address" hint="where your service asks for a token" :value="integration.token_endpoint" />
            </div>
            <MachineExample :application="application" :integration="integration" :examples="examples" />
            <p><strong>Using something else?</strong> The technical details below list the exact fields to send.</p>
            <h3>One rule that keeps your API safe</h3>
            <p>Keep the client secret and tokens on your server. Never put them in browser code, web addresses, logs or shared code.</p>
        </template>
    </GuideSteps>
</template>
