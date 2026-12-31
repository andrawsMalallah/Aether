<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import AlertBox from '../../components/AlertBox.vue';
import OperatorContact from '../../components/OperatorContact.vue';
import { route } from '../../routes';

const page = usePage();
const hasAddress = computed(() => Boolean(page.props.operatorEmail));
</script>

<template>
    <AppLayout title="Report a problem" reading>
        <AlertBox v-if="hasAddress">Write to <OperatorContact />. Never send a password, a code or a client secret.</AlertBox>
        <AlertBox v-else tone="warning">The Aether operator has not set a contact address yet.</AlertBox>

        <section class="panel stack">
            <h2>An app that looks wrong</h2>
            <p>For example, an app that pretends to be another one, or asks for your Aether password on its own page. Aether only asks for your password on Aether itself.</p>
            <p>Tell us the web address of the app, what happened and when. A picture of the page helps.</p>
            <p>Did you already allow the app? Disconnect it under <Link :href="route('account.connected-apps.index')">Connected apps</Link>.</p>
        </section>

        <section class="panel stack">
            <h2>Someone used your account</h2>
            <p>Change your password on your <Link :href="route('account.profile')">profile</Link>, then sign out the devices you do not know under <Link :href="route('account.sessions.index')">Sessions</Link>. If you cannot sign in any more, write to us from the email address of the account.</p>
        </section>

        <section class="panel stack">
            <h2>A security problem in Aether</h2>
            <p>Tell us which page or address it concerns, the steps to repeat it, and what someone could do with it.</p>
            <p>Please use only your own accounts and apps, do not open or change other people’s data, and give us time to fix the problem before you tell others.</p>
        </section>
    </AppLayout>
</template>
