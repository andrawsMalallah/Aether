<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppIcon from './AppIcon.vue';
import TextField from './TextField.vue';

// Everything else, also v-model, goes on to the text field.
const props = defineProps({ label: { type: String, required: true } });

const shown = ref(false);
const button = ref(null);
// Names the field, as a page can have several: "Show new password".
const action = computed(() => `${shown.value ? 'Hide' : 'Show'} ${props.label.charAt(0).toLowerCase()}${props.label.slice(1)}`);

// Hidden again when the form is sent: browsers then offer to save it, and it does not stay on the screen.
const hide = () => { shown.value = false; };
let form = null;
onMounted(() => {
    form = button.value.form;
    form?.addEventListener('submit', hide);
});
onBeforeUnmount(() => form?.removeEventListener('submit', hide));
</script>

<template>
    <!-- No spelling check: some browsers send the text they check to their maker. -->
    <TextField class="password-input" :label="label" :type="shown ? 'text' : 'password'" spellcheck="false" autocapitalize="none" autocorrect="off">
        <template #button>
            <button ref="button" type="button" class="icon-button tooltip-anchor" :aria-label="action" @click="shown = !shown">
                <AppIcon :name="shown ? 'hide' : 'view'" /><span class="tooltip" aria-hidden="true">{{ shown ? 'Hide' : 'Show' }}</span>
            </button>
        </template>
    </TextField>
</template>
