<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import ApplicationFields from '../../components/ApplicationFields.vue';
import ApplicationLogo from '../../components/ApplicationLogo.vue';
import BaseButton from '../../components/BaseButton.vue';
import FileField from '../../components/FileField.vue';
import ImagePreview from '../../components/ImagePreview.vue';
import PagePanel from '../../components/PagePanel.vue';
import { preparePicture } from '../../composables/preparePicture';
import { route } from '../../routes';

const props = defineProps({ application: { type: Object, required: true }, scopes: { type: Object, required: true } });

const { application } = props;
const form = useForm({
    name: application.name,
    homepage_url: application.homepage_url ?? '',
    logo: null,
    // The server refuses callbacks and identity permissions for a Machine application.
    ...(!application.machine && {
        redirect_urls: application.redirect_uris.join('\n'),
        scopes: Object.keys(application.scopes),
    }),
});

async function save() {
    if (!await preparePicture(form, 'logo')) {
        return;
    }

    // PHP reads uploaded files only from POST requests, so the real method travels as a field.
    form.transform(({ logo, ...settings }) => ({ _method: 'put', ...settings, ...(logo && { logo }) }))
        .post(route('developer.apps.update', { application: application.id }));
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
                    <FileField v-model="form.logo" name="logo" label="Upload a logo (optional)" accept="image/jpeg,image/png,image/webp" :error="form.errors.logo"
                        :help="form.logo ? 'This is a preview. Save the settings to use it.' : 'Choose a JPG, PNG or WebP picture.'" />
                </div>
            </PagePanel>
            <p v-if="!application.machine" class="muted">If you remove a permission, people may have to sign in again. If you change a return address, change it in your app too, or sign-in stops working.</p>
            <BaseButton :processing="form.processing">Save settings</BaseButton>
        </form>
    </AppLayout>
</template>
