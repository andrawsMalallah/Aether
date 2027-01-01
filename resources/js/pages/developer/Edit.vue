<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import AlertBox from '../../components/AlertBox.vue';
import ApplicationFields from '../../components/ApplicationFields.vue';
import ApplicationLogo from '../../components/ApplicationLogo.vue';
import BaseButton from '../../components/BaseButton.vue';
import FileField from '../../components/FileField.vue';
import ImagePreview from '../../components/ImagePreview.vue';
import PagePanel from '../../components/PagePanel.vue';
import TextField from '../../components/TextField.vue';
import { preparePicture } from '../../utils/preparePicture';
import { route } from '../../routes';

const props = defineProps({ application: { type: Object, required: true }, scopes: { type: Object, required: true }, passwordConfirmed: Boolean });

const { application } = props;
const form = useForm({
    name: application.name,
    homepage_url: application.homepage_url ?? '',
    logo: null,
    // The server refuses callbacks and identity permissions for a Machine application.
    ...(!application.machine && {
        privacy_url: application.privacy_url ?? '',
        redirect_urls: application.redirect_uris.join('\n'),
        logout_urls: application.post_logout_redirect_uris.join('\n'),
        scopes: Object.keys(application.scopes),
    }),
    current_password: '',
});

// The server decides when the password is needed: new return addresses.
const needsPassword = computed(() => Boolean(form.errors.current_password)
    || (!props.passwordConfirmed && !application.machine && form.redirect_urls !== application.redirect_uris.join('\n')));

async function save() {
    if (!await preparePicture(form, 'logo')) {
        return;
    }

    // PHP reads uploaded files only from POST requests, so the real method travels as a field.
    form.transform(({ logo, current_password, ...settings }) => ({
        _method: 'put', ...settings, ...(logo && { logo }), ...(needsPassword.value && { current_password }),
    })).post(route('developer.apps.update', { application: application.id }), { onError: () => form.reset('current_password') });
}
</script>

<template>
    <AppLayout title="Edit app" :description="`Change the settings of ${application.name}.`">
        <form class="stack" @submit.prevent="save">
            <ApplicationFields :form="form" :scopes="scopes" :application="application" :machine="application.machine" />
            <PagePanel id="logo-settings" title="Logo">
                <div class="image-upload">
                    <ImagePreview :file="form.logo" label="Preview of the new logo">
                        <ApplicationLogo :name="application.name" :url="application.logo_url" />
                    </ImagePreview>
                    <FileField v-model="form.logo" name="logo" label="Upload a logo (optional)" accept="image/jpeg,image/png,image/webp" :error="form.errors.logo" />
                </div>
            </PagePanel>
            <p v-if="!application.machine" class="muted">If you remove a permission, people may have to sign in again. If you change a return address, change it in your app too, or sign-in stops working.</p>
            <AlertBox v-if="application.verified" tone="warning" class="breakable">This app is verified. If you change its name, logo, privacy policy link or a return address, it has to be checked again. Until then, people see its web address instead of its name and logo.</AlertBox>
            <AlertBox v-if="application.first_party" tone="warning">This is a first-party app: people sign in without being asked. If you change a return address or add a permission, it loses its first-party mark until an administrator gives it back.</AlertBox>
            <PagePanel v-if="needsPassword" id="confirm-addresses" title="Confirm the new return addresses">
                <TextField v-model="form.current_password" name="current_password" label="Your Aether password" type="password" autocomplete="current-password" required help="Return addresses decide where people's sign-ins go." :error="form.errors.current_password" />
            </PagePanel>
            <BaseButton :processing="form.processing">Save settings</BaseButton>
        </form>
    </AppLayout>
</template>
