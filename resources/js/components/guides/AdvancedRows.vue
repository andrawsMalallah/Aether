<script setup>
import { computed, ref } from 'vue';
import BaseButton from '../BaseButton.vue';
import PagePanel from '../PagePanel.vue';
import SettingRow from '../SettingRow.vue';
import IntegrationRules from './IntegrationRules.vue';

// The less used facts about an app, in rows like those on the Keys tab.
const props = defineProps({
    application: { type: Object, required: true },
    // Null for applications that cannot be connected with a guide.
    integration: { type: Object, default: null },
});

const permissions = computed(() => Object.values(props.application.scopes));
const rulesShown = ref(false);
</script>

<template>
    <PagePanel>
        <div class="aligned-rows">
            <div class="settings">
                <SettingRow v-if="!application.machine" name="Can see">
                    <span v-for="label in permissions" :key="label" class="permission-tag">{{ label }}</span>
                    <template v-if="permissions.length === 0">No permissions approved.</template>
                </SettingRow>
                <SettingRow v-if="application.homepage_url" name="Homepage"><span class="breakable">{{ application.homepage_url }}</span></SettingRow>
                <SettingRow v-if="application.privacy_url" name="Privacy policy"><span class="breakable">{{ application.privacy_url }}</span></SettingRow>
                <template v-if="integration">
                    <SettingRow v-if="application.machine" name="Revoke address" :value="integration.revocation_endpoint" />
                    <SettingRow name="Rules">
                        {{ application.machine ? 'The exact requests your service sends.' : 'What your library must do, for experts.' }}
                        <template #action>
                            <BaseButton type="button" variant="secondary" aria-controls="expert-rules" :aria-expanded="rulesShown" @click="rulesShown = !rulesShown">{{ rulesShown ? 'Hide' : 'Show' }}</BaseButton>
                        </template>
                    </SettingRow>
                </template>
            </div>
            <div v-if="integration" id="expert-rules" class="expert-rules stack" :hidden="!rulesShown">
                <IntegrationRules :application="application" />
            </div>
        </div>
    </PagePanel>
</template>
