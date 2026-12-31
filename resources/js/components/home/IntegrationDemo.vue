<script setup>
import { computed, ref } from 'vue';
import CopyButton from '../CopyButton.vue';
import { tabFromKey } from '../../utils/tabFromKey';

// The issuer is the address of this Aether, with its scheme: https everywhere except on a developer's own computer.
const props = defineProps({ issuer: { type: String, required: true } });

// What each kind of application needs to connect. A value that starts with a slash is a path on the issuer.
const endpoints = [
    ['Discovery', '/.well-known/openid-configuration'],
    ['Authorize', '/oauth/authorize'],
    ['Token', '/oauth/token'],
    ['Client ID', 'your-client-id'],
];
const kinds = [
    {
        id: 'web',
        label: 'Web',
        details: [...endpoints, ['Secret', 'kept on your server'], ['Scopes', 'openid profile email']],
    },
    {
        id: 'browser',
        label: 'Browser',
        details: [...endpoints, ['Secret', 'none'], ['Scopes', 'openid profile email']],
    },
    {
        id: 'mobile',
        label: 'Mobile',
        details: [...endpoints, ['Secret', 'none'], ['Redirect', "your app's registered callback"]],
    },
    {
        id: 'machine',
        label: 'Machine',
        details: [['Token', '/oauth/token'], ['Grant', 'client_credentials'], ['Client ID', 'your-client-id'], ['Secret', 'kept on your server']],
    },
];
const chosenIndex = ref(0);
const kind = computed(() => kinds[chosenIndex.value]);
const tabButtons = ref([]);

const fullValue = (value) => (value.startsWith('/') ? props.issuer + value : value);

// The tabs are one stop for the Tab key, so the arrow keys move between them.
function move(event, index) {
    const target = tabFromKey(event.key, index, kinds.length);

    if (target !== undefined) {
        event.preventDefault();
        chosenIndex.value = target;
        tabButtons.value[target].focus();
    }
}

// Copied as columns, so the lines stay readable wherever they are pasted.
const copiedDetails = computed(() => kind.value.details.map(([name, value]) => name.padEnd(12) + fullValue(value)).join('\n'));
</script>

<template>
    <div class="integrate">
        <div class="integrate__top">
            <div class="integrate__kinds" role="tablist" aria-label="Kind of application">
                <button v-for="({ id, label }, index) in kinds" :id="`integrate-tab-${id}`" :key="id" ref="tabButtons" type="button" role="tab"
                    aria-controls="integrate-panel" :aria-selected="chosenIndex === index" :tabindex="chosenIndex === index ? 0 : -1"
                    @click="chosenIndex = index" @keydown="move($event, index)">
                    {{ label }}
                </button>
            </div>
            <CopyButton class="integrate__copy tooltip-anchor--below" :value="copiedDetails" label="Copy connection details" />
        </div>
        <div id="integrate-panel" class="integrate__panel" role="tabpanel" :aria-labelledby="`integrate-tab-${kind.id}`">
            <!-- Keyed by kind so the lines are new elements and slide in again after each choice. -->
            <dl :key="kind.id" class="integrate__details">
                <div v-for="[name, value] in kind.details" :key="name">
                    <dt>{{ name }}</dt>
                    <dd>{{ fullValue(value) }}</dd>
                </div>
            </dl>
        </div>
    </div>
</template>
