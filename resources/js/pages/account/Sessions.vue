<script setup>
import AppLayout from '../../layouts/AppLayout.vue';
import AlertBox from '../../components/AlertBox.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import EmptyState from '../../components/EmptyState.vue';
import FactItem from '../../components/FactItem.vue';
import FactList from '../../components/FactList.vue';
import FriendlyDate from '../../components/FriendlyDate.vue';
import PagePanel from '../../components/PagePanel.vue';
import PaginationNav from '../../components/PaginationNav.vue';
import RecordItem from '../../components/RecordItem.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { route } from '../../routes';

defineProps({ sessions: { type: Object, required: true } });
</script>

<template>
    <AppLayout title="Active sessions" description="Devices signed in to your account. Device names are our best guess." tabs="account">
        <AlertBox>Revoking a session signs that device out of Aether, but not out of your connected apps. Your other devices may be asked to sign in again sooner.</AlertBox>

        <EmptyState v-if="sessions.data.length === 0">No sessions to show yet. Refresh the page.</EmptyState>
        <PagePanel v-else>
            <ul class="records">
                <!-- The current session has no reference: it cannot be revoked from this list. -->
                <RecordItem v-for="session in sessions.data" :key="session.reference ?? 'current'" :title="session.device">
                    <template #badge><StatusBadge v-if="session.current" status="This session" /></template>
                    <FactList columns>
                        <FactItem label="IP address">{{ session.ip_address }}</FactItem>
                        <FactItem label="Last activity"><FriendlyDate :value="session.last_active" /></FactItem>
                    </FactList>
                    <ConfirmDialog v-if="!session.current" :action="route('account.sessions.revoke')" :data="{ session_reference: session.reference }" title="Revoke this session?" button="Revoke session">
                        <p>{{ session.device }} at {{ session.ip_address }} will be signed out.</p>
                    </ConfirmDialog>
                </RecordItem>
            </ul>
        </PagePanel>
        <PaginationNav :paginator="sessions" label="Session pages" />

        <PagePanel title="Revoke all other sessions" description="Sign out every device except this one.">
            <ConfirmDialog :action="route('account.sessions.revoke-others')" title="Revoke all other sessions?" button="Revoke all other sessions">
                <p>Every other device and browser will be signed out. You stay signed in here.</p>
            </ConfirmDialog>
        </PagePanel>
    </AppLayout>
</template>
