<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import ApplicationLogo from '../../components/ApplicationLogo.vue';
import BaseButton from '../../components/BaseButton.vue';
import { route } from '../../routes';

const props = defineProps({
    application: { type: Object, required: true },
    email: { type: String, required: true },
    // What the application will be able to do, in words.
    permissions: { type: Array, required: true },
    authToken: { type: String, required: true },
    // Null when the application asked for one particular person.
    switchAccountUrl: { type: String, default: null },
});

// Stays set after a successful answer, because the browser is then already leaving for the application.
const answer = ref(null);
const letAnswerAgain = () => { answer.value = null; };

function send(choice) {
    if (answer.value) {
        return;
    }

    answer.value = choice;
    router.visit(route(`passport.authorizations.${choice}`), {
        method: choice === 'approve' ? 'post' : 'delete',
        data: { auth_token: props.authToken },
        preserveState: true,
        onNetworkError: letAnswerAgain,
        // A proxy or the web server refused the answer. The message comes from inertia.js.
        onHttpException: letAnswerAgain,
    });
}
</script>

<template>
    <AuthLayout :title="`Continue to ${application.name}`" description="Choose whether to share your details with this app.">
        <ApplicationLogo :name="application.name" :url="application.logo_url" />
        <!-- An unchecked app is named by its address, which says whose it is. -->
        <p v-if="application.verified" class="breakable">{{ application.address }}</p>
        <p class="muted breakable">Signed in as {{ email }}</p>
        <!-- A full page load: switching signs out, which ends the Allow button's session. -->
        <p v-if="switchAccountUrl"><a :href="switchAccountUrl">Use another account</a></p>
        <h2 class="breakable">{{ application.name }} wants to:</h2>
        <ul class="scopes">
            <li v-for="permission in permissions" :key="permission">{{ permission }}</li>
            <li v-if="permissions.length === 0">Connect to your Aether account</li>
        </ul>
        <p v-if="application.privacy_url" class="breakable"><a :href="application.privacy_url" target="_blank" rel="noopener noreferrer">Privacy policy of {{ application.name }}</a></p>
        <form @submit.prevent="send('approve')">
            <BaseButton class="button--full" :processing="answer === 'approve'">Allow</BaseButton>
        </form>
        <form class="consent-deny" @submit.prevent="send('deny')">
            <BaseButton variant="secondary" class="button--full" :processing="answer === 'deny'">Deny</BaseButton>
        </form>
        <p>Something wrong? <Link :href="route('report')">Report this app</Link></p>
    </AuthLayout>
</template>
