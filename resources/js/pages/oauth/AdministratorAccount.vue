<script setup>
import AuthLayout from '../../layouts/AuthLayout.vue';
import BaseButton from '../../components/BaseButton.vue';
import { useSignOut } from '../../composables/useSignOut';
import { route } from '../../routes';

const { form: signOutForm, signOut } = useSignOut();
</script>

<template>
    <AuthLayout title="Use another account" description="You are signed in as an administrator. That account only manages Aether, so it cannot sign in to apps. Sign out, go back to the app and sign in with your own account.">
        <form @submit.prevent="signOut">
            <BaseButton class="button--full" :processing="signOutForm.processing">Sign out</BaseButton>
        </form>
        <BaseButton :href="route('account.overview')" variant="secondary" class="button--full">Stay signed in</BaseButton>
    </AuthLayout>
</template>
