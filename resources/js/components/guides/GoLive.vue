<script setup>
import ConfirmDialog from '../ConfirmDialog.vue';
import { route } from '../../routes';

defineProps({ application: { type: Object, required: true } });
</script>

<template>
    <ConfirmDialog :action="route('developer.apps.publish.store', { application: application.id })" :title="`Go live with ${application.name}?`" :phrase="application.name" button="Go live" variant="primary">
        <p>Everyone with a verified Aether account will be able to sign in to your app. Check your return addresses and what your app can see first.</p>
        <p>You cannot switch back to Testing yourself.</p>
    </ConfirmDialog>
</template>
