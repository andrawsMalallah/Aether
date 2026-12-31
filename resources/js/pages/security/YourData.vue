<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import FriendlyDate from '../../components/FriendlyDate.vue';
import PagePanel from '../../components/PagePanel.vue';
import PaginationNav from '../../components/PaginationNav.vue';
import RecordItem from '../../components/RecordItem.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { firstMessage } from '../../utils/fieldError';
import { friendlyDate } from '../../utils/friendlyDate';
import { route } from '../../routes';

defineProps({ administrator: Boolean, exports: { type: Object, required: true } });

const page = usePage();
const requestForm = useForm({ confirm: true });

function badgeStatus(dataExport) {
    return dataExport.available ? 'Ready' : { pending: 'Preparing', failed: 'Failed' }[dataExport.status] ?? 'Expired';
}
</script>

<template>
    <AppLayout title="Your data" description="Download a copy of your Aether data, or delete your account.">
        <PagePanel id="export-contents" title="What is included">
            <p>Your profile and settings, connected apps (also past ones), apps you registered, recent sessions and account history.</p>
            <p class="muted">Passwords, sign-in codes and pictures are left out. The file is personal, so keep it private.</p>
            <form class="stack" @submit.prevent="requestForm.post(route('account.export.store'))">
                <p class="muted">We email you when the file is ready. You then have 24 hours to download it. You can ask once per hour.</p>
                <p v-if="requestForm.errors.confirm" class="field__error" role="alert">{{ firstMessage(requestForm.errors.confirm) }}</p>
                <BaseButton :processing="requestForm.processing">Request export</BaseButton>
            </form>
        </PagePanel>

        <PagePanel title="Recent requests">
            <p v-if="page.props.errors.page" class="field__error" role="alert">{{ firstMessage(page.props.errors.page) }}</p>
            <p v-if="exports.data.length === 0" class="muted">No exports requested yet.</p>
            <ul v-else class="records">
                <RecordItem v-for="dataExport in exports.data" :key="dataExport.id" :title="`Requested ${friendlyDate(dataExport.requested_at)}`" :level="3">
                    <template #badge><StatusBadge :status="badgeStatus(dataExport)" /></template>
                    <p v-if="dataExport.available" class="record__meta">Ready. Available until <FriendlyDate :value="dataExport.expires_at" inline />.</p>
                    <p v-else-if="dataExport.status === 'pending'" class="record__meta" role="status">Being prepared. We will email you when it is ready.</p>
                    <p v-else-if="dataExport.status === 'failed'" class="record__meta">Something went wrong. You can ask again one hour after this request.</p>
                    <p v-else class="record__meta">This file is no longer available.</p>
                    <template v-if="dataExport.available" #side>
                        <BaseButton external :href="route('account.export.download', { accountExport: dataExport.id })">Download JSON</BaseButton>
                    </template>
                </RecordItem>
            </ul>
            <PaginationNav :paginator="exports" label="Account export pages" />
        </PagePanel>

        <PagePanel title="Delete account" tone="danger" description="Close your Aether account. You get 30 days to change your mind.">
            <ConfirmDialog v-if="administrator" notice title="Your account cannot be deleted" button="Delete account">
                <p>Administrators cannot delete their own account. Ask the Aether operator to help.</p>
            </ConfirmDialog>
            <BaseButton v-else variant="danger" :href="route('account.deletion.show')">Delete account</BaseButton>
        </PagePanel>
    </AppLayout>
</template>
