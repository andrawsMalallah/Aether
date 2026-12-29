<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import FactItem from '../../../components/FactItem.vue';
import FactList from '../../../components/FactList.vue';
import FriendlyDate from '../../../components/FriendlyDate.vue';
import PagePanel from '../../../components/PagePanel.vue';
import PaginationNav from '../../../components/PaginationNav.vue';
import RecordItem from '../../../components/RecordItem.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { route } from '../../../routes';

defineProps({
    user: { type: Object, required: true },
    twoFactorEnabled: Boolean,
    applications: { type: Object, required: true },
});
</script>

<template>
    <AppLayout :title="user.name" tabs="admin">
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
                    <template #badge><StatusBadge :status="application.status" /></template>
                    <p class="record__meta">{{ application.type }}</p>
                </RecordItem>
            </ul>
            <PaginationNav :paginator="applications" label="Owned application pages" />
        </PagePanel>
    </AppLayout>
</template>
