<script setup>
import { nextTick, ref } from 'vue';

// Parts of one page, one shown at a time. Each tab has a slot named after its id. All stay in the page,
// so a half-read guide or a secret that was just shown is still there on coming back.
const props = defineProps({
    // { id, label } for each tab, in order. The first one starts open.
    tabs: { type: Array, required: true },
    label: { type: String, required: true },
});

const current = ref(props.tabs[0].id);

async function open(id) {
    current.value = id;
    await nextTick();
    document.getElementById(`tab-${id}`).focus();
}

// The arrow keys move between tabs, as screen reader and keyboard users expect of a tab list.
function move(event, index) {
    const last = props.tabs.length - 1;
    const target = { ArrowRight: index === last ? 0 : index + 1, ArrowLeft: index === 0 ? last : index - 1, Home: 0, End: last }[event.key];

    if (target !== undefined) {
        event.preventDefault();
        open(props.tabs[target].id);
    }
}
</script>

<template>
    <div class="tabs">
        <div class="tabs__list" role="tablist" :aria-label="label">
            <button v-for="(tab, index) in tabs" :id="`tab-${tab.id}`" :key="tab.id" type="button" role="tab" class="tabs__tab"
                :aria-selected="current === tab.id ? 'true' : 'false'" :aria-controls="`panel-${tab.id}`" :tabindex="current === tab.id ? 0 : -1"
                @click="current = tab.id" @keydown="move($event, index)">{{ tab.label }}</button>
        </div>
        <div v-for="tab in tabs" :id="`panel-${tab.id}`" :key="tab.id" class="tabs__panel" role="tabpanel" :aria-labelledby="`tab-${tab.id}`" :hidden="current !== tab.id">
            <slot :name="tab.id" />
        </div>
    </div>
</template>
