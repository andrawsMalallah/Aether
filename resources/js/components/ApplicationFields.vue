<script setup>
import { computed } from 'vue';
import AlertBox from './AlertBox.vue';
import CheckboxField from './CheckboxField.vue';
import PagePanel from './PagePanel.vue';
import SelectField from './SelectField.vue';
import TextareaField from './TextareaField.vue';
import TextField from './TextField.vue';

// The settings shared by the "register" and "edit" forms.
const props = defineProps({
    // The page's Inertia form; these fields write their values into it.
    form: { type: Object, required: true },
    scopes: { type: [Object, Array], required: true },
    // The saved application, or null while registering a new one.
    application: { type: Object, default: null },
    machine: Boolean,
});

const applicationTypes = {
    web: 'Web app with its own server',
    spa: 'Browser app without a server',
    mobile: 'Phone or tablet app',
};
const typeHelp = {
    web: 'For example a Laravel site. It gets a client secret, which stays on your server.',
    spa: 'For example a Vue or React app that runs only in the browser. It has no client secret.',
    mobile: 'For an app people install on iPhone or Android. It has no client secret.',
};
const chosenTypeHelp = computed(() => `${typeHelp[props.form.app_type] ?? 'Choose the one that fits your app.'} You cannot change this later.`);

const forMobile = computed(() => props.application ? props.application.mobile : props.form.app_type === 'mobile');
const callbackHelp = computed(() => `Where people land after signing in. One full address per line, up to 10, without wildcards. ${forMobile.value
    ? 'Each must be an https:// link that opens your app.'
    : 'Use https://. While you build, http://localhost also works.'}`);

// The server checks each line separately and names it by position, such as "redirect_uris.0".
const callbackError = computed(() => {
    const { errors } = props.form;
    const lineWithError = Object.keys(errors).find((field) => field.startsWith('redirect_uris.'));

    return errors.redirect_uris ?? errors[lineWithError] ?? errors.redirect_urls;
});
</script>

<template>
    <PagePanel id="details" title="About your app">
        <p v-if="application" class="muted">{{ application.type }}. This type cannot be changed.</p>
        <SelectField v-else-if="!machine" v-model="form.app_type" name="app_type" label="What kind of app is it?" placeholder="Choose a type" :options="applicationTypes" :help="chosenTypeHelp" :error="form.errors.app_type" />
        <TextField v-model="form.name" name="name" label="App name" required maxlength="255" :help="machine ? null : 'People see this name when they sign in.'" :error="form.errors.name" />
        <TextField v-model="form.homepage_url" name="homepage_url" label="Homepage (optional)" type="url" maxlength="255" help="Starts with https://" :error="form.errors.homepage_url" />
        <TextareaField v-if="!machine" v-model="form.redirect_urls" name="redirect_urls" label="Return addresses (callback URLs)" rows="3" required maxlength="22000" :help="callbackHelp" :error="callbackError" />
    </PagePanel>
    <AlertBox v-if="machine">An administrator decides which APIs this app may call. Send the Aether operator your client ID and say which API you need.</AlertBox>
    <PagePanel v-else>
        <fieldset class="fieldset">
            <legend>What your app can see</legend>
            <p class="muted">Ask only for what you need. People see this list before they agree. “Sign you in” is always needed.</p>
            <CheckboxField v-for="(label, scope) in scopes" :key="scope" v-model="form.scopes" name="scopes[]" :value="scope">{{ label }}</CheckboxField>
        </fieldset>
    </PagePanel>
</template>
