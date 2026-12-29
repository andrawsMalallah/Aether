<script setup>
import AppLayout from '../../layouts/AppLayout.vue';
import AlertBox from '../../components/AlertBox.vue';
import ApplicationLogo from '../../components/ApplicationLogo.vue';
import BadgeNote from '../../components/BadgeNote.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import EmptyState from '../../components/EmptyState.vue';
import FactItem from '../../components/FactItem.vue';
import FactList from '../../components/FactList.vue';
import FriendlyDate from '../../components/FriendlyDate.vue';
import PagePanel from '../../components/PagePanel.vue';
import PaginationNav from '../../components/PaginationNav.vue';
import RecordItem from '../../components/RecordItem.vue';
import { route } from '../../routes';

defineProps({ applications: { type: Object, required: true } });
</script>

<template>
    <AppLayout title="Connected apps" description="Apps you allowed to use your Aether account." tabs="account">
        <AlertBox v-if="applications.data.length > 0">Disconnecting stops an app from using your Aether account. You may stay signed in inside the app itself, so sign out there too.</AlertBox>

        <EmptyState v-if="applications.data.length === 0">No connected apps yet. Apps you allow when signing in appear here. Some trusted apps connect without asking and are not listed.</EmptyState>
        <PagePanel v-else>
            <ul class="records">
                <RecordItem v-for="application in applications.data" :key="application.id" :title="application.name">
                    <template #media><ApplicationLogo :name="application.name" /></template>
                    <template #badge><BadgeNote v-if="application.unavailable" status="Unavailable" note="You cannot sign in with this app right now. You can still disconnect it." /></template>
                    <FactList columns>
                        <FactItem label="Last authorized"><FriendlyDate :value="application.granted_at" /></FactItem>
                        <FactItem label="Permissions you approved">{{ application.permissions.join(', ') || 'No permissions recorded.' }}</FactItem>
                    </FactList>
                    <ConfirmDialog :action="route('account.connected-apps.disconnect', { consent: application.id })" :title="`Disconnect ${application.name}?`" :phrase="application.name" button="Disconnect app">
                        <p>This app loses access to your account. You can connect it again later.</p>
                    </ConfirmDialog>
                </RecordItem>
            </ul>
        </PagePanel>
        <PaginationNav :paginator="applications" label="Connected app pages" />
    </AppLayout>
</template>
