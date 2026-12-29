<script setup>
import { computed } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import AlertBox from '../../components/AlertBox.vue';
import ApplicationLogo from '../../components/ApplicationLogo.vue';
import BaseButton from '../../components/BaseButton.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import PagePanel from '../../components/PagePanel.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import ConnectionDetails from '../../components/guides/ConnectionDetails.vue';
import MachineGuide from '../../components/guides/MachineGuide.vue';
import MachineReference from '../../components/guides/MachineReference.vue';
import MobileGuide from '../../components/guides/MobileGuide.vue';
import MobileReference from '../../components/guides/MobileReference.vue';
import WebGuide from '../../components/guides/WebGuide.vue';
import WebReference from '../../components/guides/WebReference.vue';
import { route } from '../../routes';

const props = defineProps({
    application: { type: Object, required: true },
    canUpdate: Boolean,
    canRegenerate: Boolean,
    canPublish: Boolean,
    canDelete: Boolean,
    // Null for applications that cannot be connected with a guide.
    integration: { type: Object, default: null },
    examples: { type: [Object, Array], required: true },
});

// The guides load with the page because they show the one-time client secret.
const guides = { machine: MachineGuide, mobile: MobileGuide, web: WebGuide };
const references = { machine: MachineReference, mobile: MobileReference, web: WebReference };
const kind = computed(() => {
    if (props.application.machine) {
        return 'machine';
    }

    return props.application.mobile ? 'mobile' : 'web';
});
const guideProps = computed(() => ({
    application: props.application,
    integration: props.integration,
    ...(kind.value !== 'mobile' && { examples: props.examples, canRegenerate: props.canRegenerate }),
    ...(kind.value !== 'machine' && { canPublish: props.canPublish }),
}));
const referenceProps = computed(() => ({
    integration: props.integration,
    ...(kind.value === 'web' && { application: props.application }),
}));

const deleteLabel = computed(() => props.application.machine ? 'Delete service' : 'Delete app');
const applicationRoute = (name) => route(name, { application: props.application.id });
</script>

<template>
    <AppLayout :title="application.name">
        <template #media><ApplicationLogo :name="application.name" :url="application.logo_url" /></template>
        <template #subtitle>
            <p class="muted text-with-status">{{ application.type }} <StatusBadge :status="application.status" /></p>
        </template>
        <template v-if="canUpdate" #action>
            <BaseButton variant="secondary" :href="applicationRoute('developer.apps.edit')">Edit app</BaseButton>
        </template>

        <AlertBox v-if="application.status === 'Suspended'" tone="warning">
            This app is suspended, so {{ application.machine ? 'it cannot get tokens' : 'nobody can sign in through it' }}. You can still read its settings. Contact the Aether operator for help.
        </AlertBox>

        <component :is="guides[kind]" v-if="integration" v-bind="guideProps" />
        <PagePanel v-else title="App details">
            <ConnectionDetails :application="application" :can-regenerate="canRegenerate" />
        </PagePanel>

        <PagePanel v-if="integration || !application.machine || application.homepage_url">
            <div class="folds">
                <details v-if="!application.machine">
                    <summary>What your app can see</summary>
                    <p class="muted">People agree to this list the first time they sign in:</p>
                    <ul class="scopes">
                        <li v-for="(label, scope) in application.scopes" :key="scope">{{ label }}</li>
                        <li v-if="Object.keys(application.scopes).length === 0">No permissions approved.</li>
                    </ul>
                </details>
                <details v-if="application.homepage_url">
                    <summary>Homepage</summary>
                    <p class="breakable">{{ application.homepage_url }}</p>
                </details>
                <details v-if="integration" id="technical-details">
                    <summary>Technical details for experts</summary>
                    <component :is="references[kind]" v-bind="referenceProps" />
                </details>
            </div>
        </PagePanel>

        <PagePanel v-if="canDelete" tone="danger" :title="deleteLabel"
            :description="application.machine ? 'It will lose its access to every API. This cannot be undone.' : 'Nobody will be able to sign in through it again. This cannot be undone.'">
            <ConfirmDialog :action="applicationRoute('developer.apps.delete.store')" :title="`Delete ${application.name}?`" :phrase="application.name" :button="deleteLabel">
                <p v-if="application.machine">Your service can never get a token again, and all current tokens stop working.</p>
                <p v-else>Nobody can sign in through this app again. Sign-ins in progress stop, and all current tokens end. People already signed in to your app may stay signed in.</p>
                <p>Aether keeps its record and history for administrators. This cannot be undone.</p>
            </ConfirmDialog>
        </PagePanel>
    </AppLayout>
</template>
