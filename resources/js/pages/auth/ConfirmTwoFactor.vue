<script setup>
import { Link } from '@inertiajs/vue3';
import TwoFactorCodePage from '../../components/TwoFactorCodePage.vue';
import { route } from '../../routes';
</script>

<template>
    <TwoFactorCodePage title="Confirm it is you" reason="Administration needs a code once per session." :action="route('account.two-factor.check.store')">
        <Link :href="route('account.overview')">Back to your account</Link>
    </TwoFactorCodePage>
</template>
