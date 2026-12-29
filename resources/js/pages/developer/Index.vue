<script setup>
import AppLayout from '../../layouts/AppLayout.vue';
import ApplicationLogo from '../../components/ApplicationLogo.vue';
import BaseButton from '../../components/BaseButton.vue';
import EmptyState from '../../components/EmptyState.vue';
import PagePanel from '../../components/PagePanel.vue';
import PaginationNav from '../../components/PaginationNav.vue';
import RecordItem from '../../components/RecordItem.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { route } from '../../routes';

defineProps({ applications: { type: Object, required: true } });
</script>

<template>
    <AppLayout title="My apps" description="The apps you connected to Aether. Open one to see its details and how to connect it.">
        <template #action>
            <BaseButton :href="route('developer.apps.create')">Register an app</BaseButton>
        </template>

        <EmptyState v-if="applications.data.length === 0" title="No apps yet">Register your first app, then follow three short steps to add “Sign in with Aether” to it.</EmptyState>
        <template v-else>
            <PagePanel>
                <ul class="records" aria-label="Your apps">
                    <RecordItem v-for="application in applications.data" :key="application.id" :title="application.name" :href="route('developer.apps.show', { application: application.id })">
                        <template #media><ApplicationLogo :name="application.name" :url="application.logo_url" /></template>
                        <!-- The status sits beside the name, or on a small screen beside the type, where it has more room. -->
                        <template #badge><StatusBadge class="wide-only" :status="application.status" /></template>
                        <p class="record__meta text-with-status">{{ application.type }} <StatusBadge class="narrow-only" :status="application.status" /></p>
                    </RecordItem>
                </ul>
            </PagePanel>
            <PaginationNav :paginator="applications" label="Apps pagination" />
        </template>
    </AppLayout>
</template>
