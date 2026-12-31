<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import AppIcon from '../../components/AppIcon.vue';
import ApplicationLogo from '../../components/ApplicationLogo.vue';
import BaseButton from '../../components/BaseButton.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import PaginationNav from '../../components/PaginationNav.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { route } from '../../routes';

defineProps({
    applications: { type: Object, required: true },
    // The highest number of apps, once this person has that many.
    appLimitReached: { type: Number, default: null },
});

// The picture beside each type, by the words the server sends for it.
const typeIcons = { 'Web app': 'globe', 'Browser app': 'window', 'Mobile app': 'phone', 'Machine client': 'server' };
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
                        <p class="record__meta app-card__type"><AppIcon :name="typeIcons[application.type]" />{{ application.type }}</p>
                    </div>
                    <StatusBadge :status="application.status" />
                </div>
                <div v-if="application.canUpdate || application.canDelete" class="app-card__actions">
                    <BaseButton v-if="application.canUpdate" variant="secondary" :href="route('developer.apps.edit', { application: application.id })" :aria-label="`Edit ${application.name}`">Edit</BaseButton>
                    <ConfirmDialog v-if="application.canDelete" :action="route('developer.apps.delete.store', { application: application.id })" :title="`Delete ${application.name}?`" :phrase="application.name" button="Delete" :label="`Delete ${application.name}`">
                        <p v-if="application.type === 'Machine client'">Your service can never get a token again, and all current tokens stop working.</p>
                        <p v-else>Nobody can sign in through this app again. Sign-ins in progress stop, and all current tokens end. People already signed in to your app may stay signed in.</p>
                        <p>Aether keeps its record and history for administrators. This cannot be undone.</p>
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
    </AppLayout>
</template>
