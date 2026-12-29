<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import AlertBox from '../../components/AlertBox.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import PagePanel from '../../components/PagePanel.vue';
import { route } from '../../routes';

defineProps({ administrator: Boolean, email: { type: String, required: true } });
</script>

<template>
    <AppLayout title="Delete account" tabs="account">
        <AlertBox v-if="administrator" tone="warning">Administrators cannot delete their own account. Ask the Aether operator to help.</AlertBox>
        <PagePanel v-else title="What to know first" tone="danger">
            <h3>Before you delete</h3>
            <ul>
                <li><Link :href="route('account.export.index')">Download your data</Link> if you want a copy. You cannot do this afterwards.</li>
                <li>Delete any apps you registered, even suspended ones. They cannot be moved to another account.</li>
            </ul>
            <h3>After you delete</h3>
            <ul>
                <li>You are signed out everywhere, and connected apps lose access.</li>
                <li>You have 14 days to change your mind: sign in and choose “Cancel account deletion”.</li>
                <li>Then we erase your profile, password, photo and exports. A security history and records of apps you deleted stay, without your name or email.</li>
                <li>Other apps keep the data they already have. Contact them to remove it.</li>
            </ul>
            <ConfirmDialog :action="route('account.deletion.store')" title="Delete your Aether account?" :phrase="email" button="Delete account">
                <p>You will be signed out everywhere right away. You have 14 days to change your mind.</p>
            </ConfirmDialog>
        </PagePanel>
    </AppLayout>
</template>
