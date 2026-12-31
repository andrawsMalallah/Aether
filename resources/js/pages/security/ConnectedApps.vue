<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import AlertBox from '../../components/AlertBox.vue';
import ApplicationLogo from '../../components/ApplicationLogo.vue';
import BadgeNote from '../../components/BadgeNote.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import EmptyState from '../../components/EmptyState.vue';
import FriendlyDate from '../../components/FriendlyDate.vue';
import PaginationNav from '../../components/PaginationNav.vue';
import RecordItem from '../../components/RecordItem.vue';
import { route } from '../../routes';

defineProps({ applications: { type: Object, required: true } });
</script>

<template>
    <AppLayout title="Connected apps" description="Apps you allowed to use your Aether account.">
        <AlertBox v-if="applications.data.length > 0">Disconnecting stops an app from using your Aether account. You may stay signed in inside the app itself, so sign out there too. If an app looks wrong, <Link :href="route('report')">report it</Link>.</AlertBox>

        <EmptyState v-if="applications.data.length === 0">No connected apps yet. Apps you allow when signing in appear here. Some trusted apps connect without asking and are not listed.</EmptyState>
        <ul v-else class="records records--cards">
            <RecordItem v-for="application in applications.data" :key="application.id" :title="application.name" class="panel">
                <template #media><ApplicationLogo :name="application.name" :url="application.logo_url" /></template>
                <template #badge><BadgeNote v-if="application.unavailable" status="Unavailable" note="You cannot sign in with this app right now. You can still disconnect it." /></template>
                <p class="record__meta">
                    <span class="visually-hidden">Permissions you approved: </span>{{ application.permissions.join(', ') || 'No permissions recorded.' }}
                    · <span class="visually-hidden">Last authorized: </span><FriendlyDate :value="application.granted_at" />
                </p>
                <template #side>
                    <ConfirmDialog :action="route('account.connected-apps.disconnect', { consent: application.id })" :title="`Disconnect ${application.name}?`" :phrase="application.name" button="Disconnect" :label="`Disconnect ${application.name}`">
                        <p>This app loses access to your account. You can connect it again later.</p>
                    </ConfirmDialog>
                </template>
            </RecordItem>
        </ul>
        <PaginationNav :paginator="applications" label="Connected app pages" />
    </AppLayout>
</template>
