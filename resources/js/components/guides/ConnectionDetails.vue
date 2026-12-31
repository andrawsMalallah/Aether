<script setup>
import { computed, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AlertBox from '../AlertBox.vue';
import CheckboxField from '../CheckboxField.vue';
import ConfirmDialog from '../ConfirmDialog.vue';
import CopyField from '../CopyField.vue';
import FriendlyDate from '../FriendlyDate.vue';
import SecretUnavailable from '../SecretUnavailable.vue';
import SettingRow from '../SettingRow.vue';
import { useOneTimeSecret } from '../../composables/useOneTimeSecret';
import { route } from '../../routes';

// The values a developer copies from Aether into their own app.
const props = defineProps({
    application: { type: Object, required: true },
    issuer: { type: String, default: null },
    signOutEndpoint: { type: String, default: null },
    canRegenerate: Boolean,
    oldSecretWorksUntil: { type: String, default: null },
});

const page = usePage();
const { secret, failed, reveal } = useOneTimeSecret(route('developer.apps.secret.reveal', { application: props.application.id }));
// Someone else may know the old secret, so it has to stop at once.
const leaked = ref(false);
const scopeNames = computed(() => Object.keys(props.application.scopes).join(' '));

// A new secret arrives while this page stays open, so look again after every answer from the server.
watch(() => page.props, () => {
    if (page.props.secretReady) {
        reveal();
    }
}, { immediate: true, flush: 'post' });
</script>

<template>
    <div class="settings">
        <SettingRow v-if="issuer" name="Aether address (issuer)" :value="issuer" />
        <SettingRow v-if="issuer && !application.machine" name="Discovery URL" hint="libraries ask for this or the issuer" :value="`${issuer}/.well-known/openid-configuration`" />
        <SettingRow name="Client ID" :value="application.id" />
        <div v-if="secret.clientSecret" class="settings__secret stack">
            <AlertBox tone="warning" role="status">Save your client secret now. It will not be shown again. Keep it on your server, like a password.</AlertBox>
            <CopyField id="client-secret" label="Client secret" :value="secret.clientSecret" />
            <p v-if="oldSecretWorksUntil">The old secret works until <FriendlyDate :value="oldSecretWorksUntil" inline />. Give your app the new one before then.</p>
        </div>
        <div v-else-if="failed" class="settings__secret stack"><SecretUnavailable @retry="reveal" /></div>
        <SettingRow v-else-if="application.confidential" name="Client secret">
            Hidden for safety. Keep it on your server only.<template v-if="oldSecretWorksUntil"> The old secret works until <FriendlyDate :value="oldSecretWorksUntil" inline />.</template>
            <template #action>
                <ConfirmDialog v-if="canRegenerate" :action="route('developer.apps.secret.store', { application: application.id })" title="Get a new secret?" :data="{ leaked }" :phrase="application.name" button="Get a new secret" variant="secondary">
                    <template v-if="!leaked">
                        <p>The old secret keeps working for 24 hours, so you have time to give your {{ application.machine ? 'service' : 'app' }} the new one. Nobody is interrupted.</p>
                        <p v-if="oldSecretWorksUntil">You already changed it in the last 24 hours. The secret from before that change stops working now.</p>
                    </template>
                    <p v-else-if="application.machine">The old secret and all current tokens stop working right away. Your service cannot get a new token until you give it the new secret.</p>
                    <p v-else>The old secret stops working right away. Nobody can sign in to your app until you give it the new one. Sign-ins in progress stop, and all current tokens end. People already signed in to your app may stay signed in.</p>
                    <CheckboxField v-model="leaked" name="leaked">Someone else may know the old secret. Stop it now.</CheckboxField>
                </ConfirmDialog>
            </template>
        </SettingRow>
        <SettingRow v-else name="Client secret">Not needed. This kind of app has no secret, so never add one.</SettingRow>
        <template v-if="!application.machine">
            <SettingRow v-for="(address, index) in application.redirect_uris" :key="address" :value="address"
                :name="application.redirect_uris.length > 1 ? `Return address ${index + 1} (callback URL)` : 'Return address (callback URL)'" />
            <SettingRow v-if="signOutEndpoint" name="Aether’s sign-out address" hint="where your app sends people to sign out of Aether too" :value="signOutEndpoint" />
            <SettingRow v-for="(address, index) in application.post_logout_redirect_uris" :key="address" :value="address"
                :name="application.post_logout_redirect_uris.length > 1 ? `Sign-out address ${index + 1} (post-logout URL)` : 'Sign-out address (post-logout URL)'" />
            <SettingRow v-if="scopeNames" name="Scopes" hint="what your library calls the permissions" :value="scopeNames" />
        </template>
    </div>
</template>
