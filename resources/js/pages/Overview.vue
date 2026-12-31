<script setup>
import { computed } from 'vue';
import AppLayout from '../layouts/AppLayout.vue';
import ApplicationLogo from '../components/ApplicationLogo.vue';
import BaseButton from '../components/BaseButton.vue';
import PagePanel from '../components/PagePanel.vue';
import RecordItem from '../components/RecordItem.vue';
import StatusBadge from '../components/StatusBadge.vue';
import { firstName } from '../utils/firstName';
import { route } from '../routes';

const props = defineProps({
    user: { type: Object, required: true },
    // The first few apps and how many there are: { items, total }.
    connectedApps: { type: Object, required: true },
});

const greetingName = computed(() => firstName(props.user.name));
</script>

<template>
    <AppLayout title="Overview" :heading="`Good to see you, ${greetingName}.`" description="Everything that can use your account, in one place.">
        <div class="grid grid--halves grid--even">
            <PagePanel class="grid__full" title="Connected apps">
                <template v-if="connectedApps.total === 0">
                    <p class="muted">No connected apps yet. Apps you allow when signing in appear here.</p>
                    <BaseButton variant="secondary" :href="route('account.connected-apps.index')">Open connected apps</BaseButton>
                </template>
                <template v-else>
                    <ul class="records">
                        <RecordItem v-for="application in connectedApps.items" :key="application.id" :title="application.name" :level="3">
                            <template #media><ApplicationLogo :name="application.name" :url="application.logo_url" /></template>
                            <p class="record__meta">{{ application.permissions.join(', ') || 'No permissions recorded.' }}</p>
                        </RecordItem>
                    </ul>
                    <BaseButton variant="secondary" :href="route('account.connected-apps.index')">Manage all {{ connectedApps.total }}</BaseButton>
                </template>
            </PagePanel>
            <PagePanel title="Profile">
                <div class="actions">
                    <img v-if="user.avatar_url" class="avatar" :src="user.avatar_url" alt="Your current profile photo" width="80" height="80">
                    <p class="breakable"><strong>{{ user.name }}</strong><br><span class="muted">{{ user.email }}</span></p>
                </div>
                <BaseButton variant="secondary" :href="route('account.profile')">Edit profile</BaseButton>
            </PagePanel>
            <PagePanel id="two-factor" title="Two-factor authentication">
                <template #aside><StatusBadge :status="user.two_factor_enabled ? 'On' : 'Off'" /></template>
                <p class="muted">{{ user.two_factor_enabled ? 'Asked for at every sign-in.' : 'Add a second step so a password alone cannot open your account.' }}</p>
                <BaseButton :variant="user.two_factor_enabled ? 'secondary' : 'primary'" :href="route('account.security')">{{ user.two_factor_enabled ? 'Manage' : 'Turn on' }}</BaseButton>
            </PagePanel>
            <PagePanel title="Sessions" description="See where you are signed in, and sign out devices you do not recognise.">
                <BaseButton variant="secondary" :href="route('account.sessions.index')">View sessions</BaseButton>
            </PagePanel>
            <PagePanel title="Your data" description="Download a private copy, or delete your account.">
                <BaseButton variant="secondary" :href="route('account.export.index')">Export or delete</BaseButton>
            </PagePanel>
        </div>
    </AppLayout>
</template>
