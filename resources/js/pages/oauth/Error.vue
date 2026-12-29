<script setup>
import AuthLayout from '../../layouts/AuthLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import { route } from '../../routes';
</script>

<template>
    <AuthLayout title="Cannot continue" description="Something is wrong with this app's sign-in request. Go back to the app and try again, or contact its developer.">
        <BaseButton :href="route('account.overview')" class="button--full">Go to your Aether account</BaseButton>
    </AuthLayout>
</template>
