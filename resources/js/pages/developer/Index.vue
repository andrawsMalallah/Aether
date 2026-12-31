<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import AppIcon from '../../components/AppIcon.vue';
import ApplicationLogo from '../../components/ApplicationLogo.vue';
import BaseButton from '../../components/BaseButton.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import FriendlyDate from '../../components/FriendlyDate.vue';
import OperatorContact from '../../components/OperatorContact.vue';
import PagePanel from '../../components/PagePanel.vue';
import PaginationNav from '../../components/PaginationNav.vue';
import RecordItem from '../../components/RecordItem.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { route } from '../../routes';
import { applicationStatuses, applicationTypes } from '../../utils/applicationWords';

defineProps({
    applications: { type: Object, required: true },
    // Those that can still be restored.
    deletedApplications: { type: Object, required: true },
    // The highest number of apps, once this person has that many.
    appLimitReached: { type: Number, default: null },
});

// The picture beside each type.
const typeIcons = { web: 'globe', spa: 'window', mobile: 'phone', m2m: 'server' };
</script>

<template>
    <AppLayout title="My apps" description="The apps you connected to Aether. Open one to see its details and how to connect it.">
        <p v-if="applications.data.length === 0" class="muted">No apps yet. Register your first one, then follow three short steps to add “Sign in with Aether” to it.</p>

        <!-- One card per app. The last card is the only way to register another. -->
        <ul class="app-grid" aria-label="Your apps">
            <li v-for="application in applications.data" :key="application.id" class="app-card">
                <div class="app-card__head">
                    <ApplicationLogo :name="application.name" :url="application.logo_url" />
                    <div class="app-card__about">
                        <h2 class="record__title app-card__name">
                            <Link :href="route('developer.apps.show', { application: application.id })" class="app-card__link">{{ application.name }}</Link>
                        </h2>
                        <p class="record__meta app-card__type"><AppIcon :name="typeIcons[application.type]" />{{ applicationTypes[application.type] }}</p>
                    </div>
                    <StatusBadge :status="applicationStatuses[application.status]" />
                </div>
                <div v-if="application.canUpdate || application.canDelete" class="app-card__actions">
                    <BaseButton v-if="application.canUpdate" variant="secondary" :href="route('developer.apps.edit', { application: application.id })" :aria-label="`Edit ${application.name}`">Edit</BaseButton>
                    <ConfirmDialog v-if="application.canDelete" :action="route('developer.apps.delete.store', { application: application.id })" :title="`Delete ${application.name}?`" :phrase="application.name" button="Delete" :label="`Delete ${application.name}`">
                        <p v-if="application.type === 'm2m'">Your service can no longer get a token, and all current tokens stop working.</p>
                        <p v-else>Nobody can sign in through this app any more. Sign-ins in progress stop, and all current tokens end. People already signed in to your app may stay signed in.</p>
                        <p>You can restore it on this page for 30 days. After that it is gone for good.</p>
                    </ConfirmDialog>
                </div>
            </li>
            <li v-if="appLimitReached === null" class="app-card app-card--new">
                <AppIcon name="plus" />
                <Link :href="route('developer.apps.create')" class="app-card__link">Register an app</Link>
            </li>
        </ul>
        <p v-if="appLimitReached !== null" class="muted">You have {{ appLimitReached }} {{ appLimitReached === 1 ? 'app' : 'apps' }}, the most you can have. To register another one, delete one you no longer use first.</p>
        <PaginationNav v-if="applications.data.length > 0" :paginator="applications" label="Apps pagination" />

        <PagePanel v-if="deletedApplications.total > 0" title="Recently deleted">
            <ul class="records">
                <RecordItem v-for="application in deletedApplications.data" :key="application.id" :title="application.name" :level="3">
                    <p class="record__meta">{{ applicationTypes[application.type] }}</p>
                    <p v-if="application.canUndelete" class="record__meta">You can restore it until <FriendlyDate :value="application.restorable_until" inline />.</p>
                    <p v-else class="record__meta">An administrator deleted this app and can restore it until <FriendlyDate :value="application.restorable_until" inline />. For help, contact <OperatorContact />.</p>
                    <template v-if="application.canUndelete" #side>
                        <ConfirmDialog :action="route('developer.apps.undelete', { application: application.id })" :title="`Restore ${application.name}?`" button="Restore" :label="`Restore ${application.name}`" variant="secondary">
                            <p v-if="application.type === 'm2m'">Your service returns to Testing. An administrator has to approve it again before it can call APIs.</p>
                            <p v-else>Your app returns to Testing, where only you can sign in. You can then go live again.</p>
                            <p>If your app was suspended, it is still suspended. Old tokens stay invalid. If it uses a client secret, you get a new one and the old one no longer works.</p>
                        </ConfirmDialog>
                    </template>
                </RecordItem>
            </ul>
            <PaginationNav :paginator="deletedApplications" label="Deleted app pages" />
        </PagePanel>
    </AppLayout>
</template>
