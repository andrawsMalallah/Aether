<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import AlertBox from '../../../components/AlertBox.vue';
import ApplicationLogo from '../../../components/ApplicationLogo.vue';
import BaseButton from '../../../components/BaseButton.vue';
import ConfirmDialog from '../../../components/ConfirmDialog.vue';
import DeleteApplicationText from '../../../components/DeleteApplicationText.vue';
import FactItem from '../../../components/FactItem.vue';
import FactList from '../../../components/FactList.vue';
import FriendlyDate from '../../../components/FriendlyDate.vue';
import PagePanel from '../../../components/PagePanel.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { route } from '../../../routes';
import { applicationStatuses, applicationTypes } from '../../../utils/applicationWords';

const props = defineProps({
    application: { type: Object, required: true },
    ownerSuspended: Boolean,
    canSuspend: Boolean,
    canRevokeTokens: Boolean,
    // Ends a suspension. "canUndelete" is about a deleted app.
    canRestore: Boolean,
    canDelete: Boolean,
    canUndelete: Boolean,
    // Null unless the app is deleted and Aether knows since when.
    restorableUntil: { type: String, default: null },
    canApproveMachine: Boolean,
    canVerify: Boolean,
    canRemoveVerification: Boolean,
    // Sent back when verifying, so the server can tell whether the app changed in the meantime.
    publicDetailsHash: { type: String, required: true },
    canTurnOnApi: Boolean,
    canTurnOffApi: Boolean,
    canAddFirstParty: Boolean,
    canRemoveFirstParty: Boolean,
    // How many machine apps would lose access if this app stopped being an API.
    servicesUsingApi: { type: Number, default: 0 },
});

const deleted = computed(() => props.application.status === 'deleted');
const applicationRoute = (name) => route(name, { application: props.application.id });
</script>

<template>
    <AppLayout :title="application.name">
        <template #media><ApplicationLogo :name="application.name" :url="application.logo_url" /></template>
        <template #subtitle>
            <p class="muted text-with-status">{{ applicationTypes[application.type] }} <StatusBadge :status="applicationStatuses[application.status]" /></p>
        </template>
        <template v-if="application.machine && canApproveMachine" #action>
            <BaseButton :href="applicationRoute('admin.apps.machine.approve.confirm')">Approve</BaseButton>
        </template>

        <AlertBox v-if="canUndelete" tone="warning">This app is deleted. You can restore it until <FriendlyDate :value="restorableUntil" inline />. After that it is gone for good.</AlertBox>
        <AlertBox v-else-if="deleted" tone="warning">This app is deleted and cannot be restored.</AlertBox>
        <AlertBox v-if="ownerSuspended && !deleted" tone="warning">The owner's account is suspended, so this app does not work. It works again once the owner is restored.</AlertBox>
        <AlertBox v-if="application.machine && !deleted">This service can call APIs only while it is Live, after an administrator approves it. Restoring it is not an approval.</AlertBox>

        <PagePanel title="Details">
            <FactList columns>
                <FactItem label="Client ID">{{ application.id }}</FactItem>
                <FactItem label="Type">{{ applicationTypes[application.type] }}</FactItem>
                <FactItem label="Status">{{ applicationStatuses[application.status] }}</FactItem>
                <FactItem label="Owner">
                    <Link v-if="application.owner" :href="route('admin.users.show', { user: application.owner.id })">{{ application.owner.name }}</Link>
                    <template v-else>No owner</template>
                </FactItem>
                <FactItem v-if="application.privacy_url" label="Privacy policy">
                    <a class="breakable" :href="application.privacy_url" target="_blank" rel="noopener noreferrer">{{ application.privacy_url }}</a>
                </FactItem>
            </FactList>
        </PagePanel>

        <PagePanel title="Return addresses (callback URLs)">
            <ul class="breakable">
                <li v-for="callback in application.redirect_uris" :key="callback">{{ callback }}</li>
                <li v-if="application.redirect_uris.length === 0">No return addresses.</li>
            </ul>
        </PagePanel>

        <PagePanel v-if="application.post_logout_redirect_uris.length > 0" title="Sign-out addresses">
            <ul class="breakable">
                <li v-for="address in application.post_logout_redirect_uris" :key="address">{{ address }}</li>
            </ul>
        </PagePanel>

        <PagePanel title="Permissions">
            <ul class="breakable">
                <li v-for="(label, scope) in application.scopes" :key="scope">{{ scope }} · {{ label }}</li>
                <li v-if="Object.keys(application.scopes).length === 0">No permissions.</li>
            </ul>
        </PagePanel>

        <PagePanel v-if="canVerify || canRemoveVerification" title="Verification">
            <template #aside><StatusBadge :status="application.verified ? 'Verified' : 'Unverified'" /></template>
            <p class="muted breakable">{{ application.verified ? 'People see the name, logo and privacy policy link of this app when they sign in.' : `People see ${application.address} instead of the name and logo until you verify this app.` }}</p>
            <ConfirmDialog v-if="canVerify" :action="applicationRoute('admin.apps.verify')" :data="{ seen: publicDetailsHash }" :title="`Verify ${application.name}?`" :phrase="application.name" button="Verify" variant="primary">
                <p class="breakable">Check that the name and logo belong to the people behind {{ application.address }}, open the privacy policy link if there is one, and look at every return address.</p>
                <p>If the name, logo, privacy policy link or a return address changes later, the app has to be verified again. Aether emails the owner.</p>
            </ConfirmDialog>
            <ConfirmDialog v-else :action="applicationRoute('admin.apps.verification.remove')" :title="`Remove the verification of ${application.name}?`" button="Remove verification">
                <p class="breakable">The app keeps working, but people see {{ application.address }} instead of its name and logo. Aether emails the owner.</p>
            </ConfirmDialog>
        </PagePanel>

        <PagePanel v-if="canTurnOnApi || canTurnOffApi" title="API for machine apps">
            <template #aside><StatusBadge :status="application.api ? 'On' : 'Off'" /></template>
            <p class="muted">Turn this on if this app is an API that machine apps may call. You can then choose it when you approve a machine app.</p>
            <AlertBox v-if="application.api && application.status !== 'live'" tone="warning">This app is not Live, so you cannot choose it for a machine app yet.</AlertBox>
            <ConfirmDialog v-if="canTurnOnApi" :action="applicationRoute('admin.apps.api.turn-on')" :title="`Make ${application.name} an API?`" button="Turn on API access" variant="secondary">
                <p>Machine apps can then be approved for it. Nothing can call it yet: you approve each machine app yourself.</p>
            </ConfirmDialog>
            <ConfirmDialog v-else :action="applicationRoute('admin.apps.api.turn-off')" :title="`Turn off API access for ${application.name}?`" :phrase="application.name" button="Turn off API access">
                <p v-if="servicesUsingApi === 0">No machine app uses this API.</p>
                <template v-else>
                    <p>{{ servicesUsingApi === 1 ? '1 machine app loses its access' : `${servicesUsingApi} machine apps lose their access` }} to this API right away.</p>
                    <p>Turning it on again does not bring that back. To give a machine app access again, suspend it, restore it and approve it again.</p>
                </template>
            </ConfirmDialog>
        </PagePanel>

        <PagePanel v-if="!application.machine && !deleted" title="First-party app">
            <template #aside><StatusBadge :status="application.first_party ? 'On' : 'Off'" /></template>
            <p class="muted">People sign in to a first-party app without being asked to allow it. Use this only for apps you run yourself.</p>
            <ConfirmDialog v-if="canAddFirstParty" :action="applicationRoute('admin.apps.first-party.add')" :title="`Make ${application.name} first-party?`" :phrase="application.name" button="Make first-party" variant="secondary">
                <p>Everyone who opens this app while signed in to Aether is signed in there at once. The app gets the permissions listed on this page, and nobody is asked.</p>
                <p>This ends when a return address changes, a permission is added or the app is suspended. Aether emails the owner.</p>
            </ConfirmDialog>
            <ConfirmDialog v-else-if="canRemoveFirstParty" :action="applicationRoute('admin.apps.first-party.remove')" :title="`Remove the first-party mark from ${application.name}?`" button="Remove first-party mark">
                <p>The app keeps working, but people are asked to allow it before they sign in. Aether emails the owner.</p>
            </ConfirmDialog>
            <p v-else>Only a Live app whose return addresses all start with https:// can be first-party.</p>
        </PagePanel>

        <PagePanel v-if="canSuspend || canRestore || canRevokeTokens || canDelete || canUndelete" title="Administrative actions" tone="danger">
            <template v-if="!canSuspend && canRestore">
                <p>{{ application.machine ? 'This service is suspended. Restoring returns it to Testing, where it needs approval before it can call APIs.' : 'This application is suspended. Restore it to let its owner sign in again.' }}</p>
                <AlertBox v-if="application.owner === null && !application.machine" tone="warning">No owner is assigned. In Testing only the owner can sign in, so assign one first.</AlertBox>
            </template>
            <div class="actions">
                <ConfirmDialog v-if="canSuspend" :action="applicationRoute('admin.apps.suspend')" :title="`Suspend ${application.name}?`" :phrase="application.name" button="Suspend application">
                    <p>The app loses its access right away, and nobody can sign in through it. People already signed in to the app may stay signed in there.</p>
                    <p>You can restore it later. It then returns to Testing.</p>
                </ConfirmDialog>
                <ConfirmDialog v-else-if="canRestore" :action="applicationRoute('admin.apps.restore')" :title="`Restore ${application.name}?`" button="Restore application" variant="primary">
                    <p v-if="application.machine">The service returns to Testing. It cannot call APIs until it is approved again. Old tokens stay invalid.</p>
                    <template v-else>
                        <p>The application returns to Testing, where only its owner can sign in. Old tokens stay invalid. The owner can choose to go live again.</p>
                        <p v-if="application.owner === null">No owner is assigned, so nobody can sign in while this app is Testing.</p>
                    </template>
                </ConfirmDialog>
                <ConfirmDialog v-if="canRevokeTokens" :action="applicationRoute('admin.apps.tokens.revoke')" :title="`Revoke the tokens of ${application.name}?`" :phrase="application.name" button="Revoke tokens">
                    <p>The app's current access and any sign-ins in progress end now. Its settings and client secret stay the same. People already signed in to the app may stay signed in there.</p>
                    <p>The app can still get new access. To stop that too, suspend it instead.</p>
                </ConfirmDialog>
                <ConfirmDialog v-if="canDelete" method="delete" :action="applicationRoute('admin.apps.destroy')" :title="`Delete ${application.name}?`" :phrase="application.name" button="Delete application">
                    <DeleteApplicationText />
                </ConfirmDialog>
                <ConfirmDialog v-if="canUndelete" :action="applicationRoute('admin.apps.undelete')" :title="`Restore ${application.name}?`" button="Restore application" variant="primary">
                    <p>The app returns to Testing. If it was suspended before it was deleted, it is still suspended. Old tokens stay invalid.</p>
                    <p>Its old client secret no longer works. Aether emails the owner, who has to get a new one.</p>
                </ConfirmDialog>
            </div>
        </PagePanel>
    </AppLayout>
</template>
