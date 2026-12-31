<script setup>
import { computed } from 'vue';
import ExternalLink from '../ExternalLink.vue';
import FactItem from '../FactItem.vue';
import { rulesFor } from '../../utils/integrationRules';

// What the library or service of this app must do, for experts.
const props = defineProps({ application: { type: Object, required: true } });

const rules = computed(() => rulesFor(props.application));

// Every second part of the text stood between backticks, so it is code.
const parts = (text) => text.split('`').map((words, index) => ({ words, code: index % 2 === 1 }));
</script>

<template>
    <p v-if="!application.machine" class="muted">A good library does all of this. Use the list to check its settings.</p>
    <dl class="rules">
        <FactItem v-for="rule in rules" :key="rule.label" :label="rule.label">
            <template v-for="({ words, code }, index) in parts(rule.text)" :key="index"><code v-if="code">{{ words }}</code><template v-else>{{ words }}</template></template>
        </FactItem>
    </dl>
    <p v-if="application.mobile">Full rules: <ExternalLink href="https://www.rfc-editor.org/rfc/rfc8252">OAuth 2.0 for Native Apps</ExternalLink>.</p>
    <p v-else-if="!application.machine">Full rules: <ExternalLink href="https://openid.net/specs/openid-connect-core-1_0.html">OpenID Connect</ExternalLink> and <ExternalLink href="https://www.rfc-editor.org/rfc/rfc7636">PKCE</ExternalLink>.</p>
</template>
