<script setup>
import { computed } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import AlertBox from '../../components/AlertBox.vue';
import ApplicationLogo from '../../components/ApplicationLogo.vue';
import OperatorContact from '../../components/OperatorContact.vue';
import BaseTabs from '../../components/BaseTabs.vue';
import PagePanel from '../../components/PagePanel.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import AdvancedRows from '../../components/guides/AdvancedRows.vue';
import AiPrompt from '../../components/guides/AiPrompt.vue';
import ConnectionDetails from '../../components/guides/ConnectionDetails.vue';
import GoLive from '../../components/guides/GoLive.vue';
import MachineGuide from '../../components/guides/MachineGuide.vue';
import MobileGuide from '../../components/guides/MobileGuide.vue';
import WebGuide from '../../components/guides/WebGuide.vue';
import { applicationStatuses, applicationTypes } from '../../utils/applicationWords';

const props = defineProps({
    application: { type: Object, required: true },
    canRegenerate: Boolean,
    canPublish: Boolean,
    // Null unless a normal secret change was made in the last day.
    oldSecretWorksUntil: { type: String, default: null },
    // Null for applications that cannot be connected with a guide.
    integration: { type: Object, default: null },
    // Null unless this is a Browser app.
    examples: { type: Object, default: null },
});

// The guides load with the page because they show the one-time client secret.
const guides = { machine: MachineGuide, mobile: MobileGuide, web: WebGuide };
const kind = computed(() => {
    if (props.application.machine) {
        return 'machine';
    }

    return props.application.mobile ? 'mobile' : 'web';
});
const guideProps = computed(() => ({
    application: props.application,
    integration: props.integration,
    ...(kind.value === 'web' && { examples: props.examples }),
    ...(kind.value !== 'machine' && { canPublish: props.canPublish }),
}));
// A tab with nothing in it is left out.
const tabs = computed(() => [
    { id: 'keys', label: 'Keys' },
    ...(props.integration ? [{ id: 'setup', label: 'Set up' }, { id: 'ai', label: 'AI' }] : []),
    ...(props.integration || !props.application.machine || props.application.homepage_url ? [{ id: 'advanced', label: 'Advanced' }] : []),
]);
</script>

<template>
    <AppLayout :title="application.name">
        <template #media><ApplicationLogo :name="application.name" :url="application.logo_url" /></template>
        <template #subtitle>
            <p class="muted text-with-status">{{ applicationTypes[application.type] }} <StatusBadge :status="applicationStatuses[application.status]" /> <StatusBadge v-if="application.verified" status="Verified" /></p>
        </template>

        <AlertBox v-if="application.status === 'suspended'" tone="warning">
            This app is suspended, so {{ application.machine ? 'it cannot get tokens' : 'nobody can sign in through it' }}. You can still read its settings. For help, contact <OperatorContact />.
        </AlertBox>

        <AlertBox v-if="canPublish">
            Only you can sign in to this app while it is in Testing. When it works, go live so that everyone can.
            <template #action><GoLive :application="application" /></template>
        </AlertBox>

        <AlertBox v-if="application.status !== 'suspended' && !application.machine && !application.verified" class="breakable">
            Aether has not checked this app yet. {{ canPublish ? 'Once it is live,' : 'It works, but' }} people see {{ application.address }} instead of its name and logo. To have it checked, contact <OperatorContact />.
        </AlertBox>

        <BaseTabs :tabs="tabs" label="Parts of this page">
            <template #keys>
                <PagePanel>
                    <div class="aligned-rows">
                        <ConnectionDetails :application="application" :issuer="integration?.issuer" :sign-out-endpoint="integration?.end_session_endpoint" :can-regenerate="canRegenerate" :old-secret-works-until="oldSecretWorksUntil" />
                    </div>
                    <p v-if="integration" class="muted">To connect your {{ application.machine ? 'service' : 'app' }}, open the Set up tab and follow the steps.</p>
                </PagePanel>
            </template>
            <template #setup>
                <component :is="guides[kind]" v-bind="guideProps" />
            </template>
            <template v-if="integration" #ai>
                <AiPrompt :application="application" :integration="integration" />
            </template>
            <template #advanced>
                <AdvancedRows :application="application" :integration="integration" />
            </template>
        </BaseTabs>
    </AppLayout>
</template>
