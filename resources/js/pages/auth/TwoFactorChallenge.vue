<script setup>
import { Link } from '@inertiajs/vue3';
import TwoFactorCodePage from '../../components/TwoFactorCodePage.vue';
import { route } from '../../routes';
</script>

<template>
    <TwoFactorCodePage title="Verify your sign-in" :action="route('two-factor.login.store')">
        <Link :href="route('login')">Back to sign in</Link>
    </TwoFactorCodePage>
</template>
