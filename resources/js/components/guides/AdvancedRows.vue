<script setup>
import { computed, ref } from 'vue';
import BaseButton from '../BaseButton.vue';
import PagePanel from '../PagePanel.vue';
import SettingRow from '../SettingRow.vue';
import MachineReference from './MachineReference.vue';
import MobileReference from './MobileReference.vue';
import WebReference from './WebReference.vue';

// The less used facts about an app, in rows like those on the Keys tab.
const props = defineProps({
    application: { type: Object, required: true },
    // Null for applications that cannot be connected with a guide.
    integration: { type: Object, default: null },
    kind: { type: String, required: true },
});

const references = { machine: MachineReference, mobile: MobileReference, web: WebReference };
const referenceProps = computed(() => props.kind === 'web' ? { application: props.application } : {});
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
                <template v-if="integration">
                    <SettingRow v-if="application.machine" name="Revoke address" :value="integration.revocation_endpoint" />
                    <SettingRow v-else name="Discovery URL" :value="`${integration.issuer}/.well-known/openid-configuration`" />
                    <SettingRow name="Rules">
                        {{ application.machine ? 'The exact requests your service sends.' : 'What your library must do, for experts.' }}
                        <template #action>
                            <BaseButton type="button" variant="secondary" aria-controls="expert-rules" :aria-expanded="rulesShown" @click="rulesShown = !rulesShown">{{ rulesShown ? 'Hide' : 'Show' }}</BaseButton>
                        </template>
                    </SettingRow>
                </template>
            </div>
            <div v-if="integration" id="expert-rules" class="expert-rules stack" :hidden="!rulesShown">
                <component :is="references[kind]" v-bind="referenceProps" />
            </div>
        </div>
    </PagePanel>
</template>
