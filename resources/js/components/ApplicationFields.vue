<script setup>
import { computed } from 'vue';
import AddressList from './AddressList.vue';
import AlertBox from './AlertBox.vue';
import CheckboxField from './CheckboxField.vue';
import OperatorContact from './OperatorContact.vue';
import PagePanel from './PagePanel.vue';
import SelectField from './SelectField.vue';
import TextField from './TextField.vue';
import { applicationTypes } from '../utils/applicationWords';
import { firstMessage } from '../utils/fieldError';

// The settings shared by the "register" and "edit" forms.
const props = defineProps({
    // The page's Inertia form; these fields write their values into it.
    form: { type: Object, required: true },
    scopes: { type: [Object, Array], required: true },
    // The saved application, or null while registering a new one.
    application: { type: Object, default: null },
    machine: Boolean,
});

// Longer than the usual words, because here people still have to choose.
const typeChoices = {
    web: 'Web app with its own server',
    spa: 'Browser app without a server',
    mobile: 'Phone, tablet or desktop app',
};
const typeHelp = {
    web: 'For example a Laravel site. It gets a client secret, which stays on your server.',
    spa: 'For example a Vue or React app that runs only in the browser. It has no client secret.',
    mobile: 'For an app people install on a phone or computer, or a command-line tool. It has no client secret.',
};
const chosenTypeHelp = computed(() => `${typeHelp[props.form.app_type] ?? 'Choose the one that fits your app.'} You cannot change this later.`);

const forMobile = computed(() => props.application ? props.application.mobile : props.form.app_type === 'mobile');
const forBrowser = computed(() => props.application ? !props.application.confidential && !props.application.mobile : props.form.app_type === 'spa');
const callbackHelp = computed(() => [
    'The page in your app that people come back to after signing in, where the sign-in is finished. Up to 10 full addresses, without wildcards.',
    forMobile.value ? 'On a phone: an https:// link that opens your app. On a computer: http://127.0.0.1 with your path. There any port works.' : 'Use https://. While you build, http://localhost also works.',
    ...(forBrowser.value ? ['Aether lets your app connect from these web addresses only.'] : []),
].join(' '));
const logoutHelp = 'After signing out of your app, people can sign out of Aether too. List the pages they may come back to. Your app sends them to Aether’s sign-out address, which is on the Keys tab.';
</script>

<template>
    <PagePanel id="details" title="About your app">
        <p v-if="application" class="muted">{{ applicationTypes[application.type] }}. This type cannot be changed.</p>
        <SelectField v-else-if="!machine" v-model="form.app_type" name="app_type" label="What kind of app is it?" placeholder="Choose a type" :options="typeChoices" :help="chosenTypeHelp" :error="form.errors.app_type" />
        <TextField v-model="form.name" name="name" label="App name" required maxlength="255" :help="machine ? null : 'People see this name once Aether has checked your app. Until then they see its web address.'" :error="form.errors.name" />
        <TextField v-model="form.homepage_url" name="homepage_url" label="Homepage (optional)" type="url" maxlength="255" help="Starts with https://" :error="form.errors.homepage_url" />
        <TextField v-if="!machine" v-model="form.privacy_url" name="privacy_url" label="Privacy policy (optional)" type="url" maxlength="255" help="Starts with https://. People see this link when they are asked to allow your app, once Aether has checked it." :error="form.errors.privacy_url" />
        <template v-if="!machine">
            <AddressList v-model="form.redirect_urls" name="redirect_urls" list="redirect_uris" title="Return addresses (callback URLs)" item-name="return address"
                placeholder="https://your-app.example/callback" required :errors="form.errors" :help="callbackHelp" />
            <AddressList v-model="form.logout_urls" name="logout_urls" list="post_logout_redirect_uris" title="Sign-out addresses (optional)" item-name="sign-out address"
                placeholder="https://your-app.example/signed-out" :errors="form.errors" :help="logoutHelp" />
        </template>
    </PagePanel>
    <AlertBox v-if="machine">An administrator decides which APIs this app may call. Send <OperatorContact /> your client ID and say which API you need.</AlertBox>
    <PagePanel v-else>
        <fieldset class="fieldset" :aria-describedby="form.errors.scopes ? 'scopes-error' : undefined">
            <legend>What your app can see</legend>
            <p class="muted">Ask only for what you need. People see this list before they agree. “Sign you in” is always needed.</p>
            <CheckboxField v-for="(label, scope) in scopes" :key="scope" v-model="form.scopes" name="scopes[]" :value="scope">{{ label }}</CheckboxField>
            <p v-if="form.errors.scopes" id="scopes-error" class="field__error" role="alert">{{ firstMessage(form.errors.scopes) }}</p>
        </fieldset>
    </PagePanel>
</template>
