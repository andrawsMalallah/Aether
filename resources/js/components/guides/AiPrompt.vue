<script setup>
import { computed } from 'vue';
import CopyButton from '../CopyButton.vue';
import PagePanel from '../PagePanel.vue';
import { aiPrompt } from '../../utils/aiPrompt';

// A ready-written task a developer hands to an AI coding agent.
const props = defineProps({
    application: { type: Object, required: true },
    integration: { type: Object, required: true },
});

// The names that the prompt uses. Without these values the finished app cannot sign anyone in.
const settings = computed(() => (props.application.confidential ? 'AETHER_CLIENT_ID and AETHER_CLIENT_SECRET' : 'AETHER_CLIENT_ID'));
const prompt = computed(() => aiPrompt(props.application, props.integration));
</script>

<template>
    <PagePanel>
        <div class="ai-prompt stack">
            <div class="ai-prompt__head">
                <p class="muted">Copy this and give it to an AI coding agent in your app’s project. It does not hold your client ID{{ application.confidential ? ' or secret' : '' }}: set {{ settings }} in your project yourself.</p>
                <CopyButton :value="prompt" label="Copy prompt" />
            </div>
            <p class="ai-prompt__text">{{ prompt }}</p>
        </div>
    </PagePanel>
</template>
