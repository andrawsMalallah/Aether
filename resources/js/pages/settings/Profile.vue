<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import AlertBox from '../../components/AlertBox.vue';
import BaseButton from '../../components/BaseButton.vue';
import CheckboxField from '../../components/CheckboxField.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import FileField from '../../components/FileField.vue';
import ImagePreview from '../../components/ImagePreview.vue';
import PagePanel from '../../components/PagePanel.vue';
import TextField from '../../components/TextField.vue';
import UserAvatar from '../../components/UserAvatar.vue';
import { preparePicture } from '../../utils/preparePicture';
import { route } from '../../routes';

const props = defineProps({ user: { type: Object, required: true } });

const profileForm = useForm({ name: props.user.name, avatar: null });
const emailForm = useForm({ email: '', current_password: '' });
const passwordForm = useForm({ current_password: '', password: '', password_confirmation: '', disconnect_apps: false });
// A new key replaces the file input, which is the only way to empty it.
const fileInputKey = ref(0);

async function saveProfile() {
    if (!await preparePicture(profileForm, 'avatar')) {
        return;
    }

    // PHP reads uploaded files only from POST requests, so the real method travels as a field.
    profileForm
        .transform(({ name, avatar }) => ({ _method: 'put', name, ...(avatar && { avatar }) }))
        .post(route('account.profile.update'), {
            onSuccess: () => {
                profileForm.reset('avatar');
                fileInputKey.value++;
            },
        });
}

function changeEmail() {
    emailForm.put(route('account.email.update'), {
        onSuccess: () => emailForm.reset(),
        onError: () => emailForm.reset('current_password'),
    });
}

function changePassword() {
    passwordForm.put(route('account.password.update'), { onFinish: () => passwordForm.reset() });
}
</script>

<template>
    <AppLayout title="Profile" description="Manage your profile and sign-in details.">
        <PagePanel id="profile" title="Profile">
            <div class="profile-split">
                <div class="profile-split__photo">
                    <ImagePreview :file="profileForm.avatar" label="Preview of your new profile photo" picture-class="avatar">
                        <UserAvatar :name="user.name" :url="user.avatar_url" label="Your current profile photo" :size="144" />
                    </ImagePreview>
                </div>
                <!-- Outside the form below, because a dialog has a form of its own. -->
                <ConfirmDialog v-if="user.avatar_url && !profileForm.avatar" class="profile-split__remove" :action="route('account.avatar.remove')" method="delete" title="Remove your photo?" button="Remove photo" variant="secondary">
                    <p>Aether shows your initials instead. You can add a new photo at any time.</p>
                </ConfirmDialog>
                <form class="profile-split__form" @submit.prevent="saveProfile">
                    <div class="profile-split__fields stack">
                        <TextField v-model="profileForm.name" name="name" label="Name" autocomplete="name" required maxlength="255" :error="profileForm.errors.name" />
                        <FileField :key="fileInputKey" v-model="profileForm.avatar" name="avatar" label="Profile photo" accept="image/jpeg,image/png,image/webp" :error="profileForm.errors.avatar" />
                    </div>
                    <div class="profile-split__actions">
                        <BaseButton :processing="profileForm.processing">Save profile</BaseButton>
                    </div>
                </form>
            </div>
        </PagePanel>

        <div class="grid grid--halves">
            <PagePanel title="Email address" :description="`Your current address is ${user.email}.`">
                <AlertBox v-if="user.pending_email" role="status">Open the link we sent to {{ user.pending_email }}. Until then, your current address stays active.</AlertBox>
                <form class="stack" @submit.prevent="changeEmail">
                    <TextField v-model="emailForm.email" name="email" label="New email address" type="email" autocomplete="email" required :error="emailForm.errors.email" />
                    <TextField id="email-current-password" v-model="emailForm.current_password" name="current_password" label="Current password" type="password" autocomplete="current-password" required :error="emailForm.errors.current_password" />
                    <BaseButton :processing="emailForm.processing">Send confirmation link</BaseButton>
                </form>
            </PagePanel>

            <PagePanel title="Password" description="Changing your password signs out your other sessions.">
                <form class="stack" @submit.prevent="changePassword">
                    <TextField id="password-current-password" v-model="passwordForm.current_password" name="current_password" label="Current password" type="password" autocomplete="current-password" required :error="passwordForm.errors.current_password" />
                    <TextField v-model="passwordForm.password" name="password" label="New password" type="password" autocomplete="new-password" required minlength="8" :error="passwordForm.errors.password" />
                    <TextField v-model="passwordForm.password_confirmation" name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required :error="passwordForm.errors.password_confirmation" />
                    <CheckboxField v-model="passwordForm.disconnect_apps" name="disconnect_apps">Also disconnect my apps</CheckboxField>
                    <BaseButton :processing="passwordForm.processing">Change password</BaseButton>
                </form>
            </PagePanel>
        </div>
    </AppLayout>
</template>
