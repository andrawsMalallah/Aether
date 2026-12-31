<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import ConfirmDialog from '../../../components/ConfirmDialog.vue';
import FactItem from '../../../components/FactItem.vue';
import FactList from '../../../components/FactList.vue';
import FriendlyDate from '../../../components/FriendlyDate.vue';
import PagePanel from '../../../components/PagePanel.vue';
import PaginationNav from '../../../components/PaginationNav.vue';
import RecordItem from '../../../components/RecordItem.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import SuspendUserText from '../../../components/SuspendUserText.vue';
import { route } from '../../../routes';
import { applicationStatuses, applicationTypes } from '../../../utils/applicationWords';

const props = defineProps({
    user: { type: Object, required: true },
    twoFactorEnabled: Boolean,
    applications: { type: Object, required: true },
    can: { type: Object, required: true },
});

const userRoute = (name) => route(name, { user: props.user.id });
const hasActions = computed(() => Object.values(props.can).includes(true));
</script>

<template>
    <AppLayout :title="user.name">
        <template v-if="user.suspended" #subtitle>
            <p class="muted text-with-status">Cannot sign in <StatusBadge status="Suspended" /></p>
        </template>

        <PagePanel title="Details">
            <FactList columns>
                <FactItem label="User ID">{{ user.id }}</FactItem>
                <FactItem label="Email">{{ user.email }}</FactItem>
                <FactItem label="Email verification">{{ user.verified ? 'Verified' : 'Unverified' }}</FactItem>
                <FactItem label="Roles">{{ user.roles.join(', ') }}</FactItem>
                <FactItem label="Two-factor authentication">{{ twoFactorEnabled ? 'Enabled and confirmed' : 'Not confirmed' }}</FactItem>
                <FactItem label="Joined"><FriendlyDate v-if="user.joined_at" :value="user.joined_at" /><template v-else>Not recorded</template></FactItem>
            </FactList>
            <p><Link :href="route('admin.audit.index')" :data="{ actor: user.id }">View recorded events for this user</Link></p>
            <p class="muted">Events show the account involved. They do not prove who made the request.</p>
        </PagePanel>

        <PagePanel title="Owned applications">
            <p v-if="applications.data.length === 0" class="muted">No owned applications.</p>
            <ul v-else class="records">
                <RecordItem v-for="application in applications.data" :key="application.id" :title="application.name" :href="route('admin.apps.show', { application: application.id })" :level="3">
                    <template #badge><StatusBadge :status="applicationStatuses[application.status]" /></template>
                    <p class="record__meta">{{ applicationTypes[application.type] }}</p>
                </RecordItem>
            </ul>
            <PaginationNav :paginator="applications" label="Owned application pages" />
        </PagePanel>

        <PagePanel v-if="hasActions" title="Administrative actions" tone="danger">
            <p v-if="can.requirePasswordReset && !can.addAdministrator" class="muted">To become an administrator, this person needs a verified email address and two-factor authentication.</p>
            <div class="actions">
                <ConfirmDialog v-if="can.signOut" :action="userRoute('admin.users.sign-out')" :title="`Sign ${user.name} out?`" button="Sign out everywhere" variant="secondary">
                    <p>This ends every session of this person. They can sign in again, and their connected apps keep their access.</p>
                </ConfirmDialog>
                <ConfirmDialog v-if="can.addAdministrator" :action="userRoute('admin.users.add-administrator')" :title="`Make ${user.name} an administrator?`" :phrase="user.name" button="Make administrator" variant="secondary">
                    <p>They will be able to see every account and app, and suspend them, just like you. Aether emails them and all other administrators.</p>
                </ConfirmDialog>
                <ConfirmDialog v-if="can.requirePasswordReset" :action="userRoute('admin.users.require-password-reset')" :title="`Make ${user.name} choose a new password?`" :phrase="user.name" button="Force password reset">
                    <p>The old password stops working now. This person is signed out everywhere, their apps are disconnected, and Aether emails them a link to choose a new password.</p>
                    <p>Use this when someone else may know the password. If someone else can read their email too, suspend the account instead.</p>
                </ConfirmDialog>
                <ConfirmDialog v-if="can.suspend" :action="userRoute('admin.users.suspend')" :title="`Suspend ${user.name}?`" :phrase="user.name" button="Suspend account">
                    <SuspendUserText />
                </ConfirmDialog>
                <ConfirmDialog v-if="can.restore" :action="userRoute('admin.users.restore')" :title="`Restore ${user.name}?`" button="Restore account" variant="primary">
                    <SuspendUserText restore />
                </ConfirmDialog>
                <ConfirmDialog v-if="can.removeAdministrator" :action="userRoute('admin.users.remove-administrator')" :title="`Remove ${user.name} as administrator?`" :phrase="user.name" button="Remove administrator">
                    <p>They can no longer open the administration. Their own account keeps working. Aether emails them and all other administrators.</p>
                </ConfirmDialog>
            </div>
        </PagePanel>
    </AppLayout>
</template>
