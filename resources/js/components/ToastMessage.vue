<script setup>
import { computed, ref } from 'vue';
import AppIcon from './AppIcon.vue';
import { removeToast } from '../composables/useToasts';

const props = defineProps({ toast: { type: Object, required: true }, sticky: Boolean });

const root = ref(null);
const leaving = ref(false);
const failed = computed(() => props.toast.tone === 'error');

// Errors stay until closed. Other messages leave after long enough to read them; hovering or focusing pauses.
const readingTime = Math.min(16000, Math.max(6000, props.toast.message.length * 75));

function dismiss() {
    leaving.value = true;
    // With reduced motion there is no animation to wait for.
    requestAnimationFrame(() => {
        if (root.value && getComputedStyle(root.value).animationName === 'none') {
            removeToast(props.toast.id);
        }
    });
}

function finishLeaving() {
    if (leaving.value) {
        removeToast(props.toast.id);
    }
}
</script>

<template>
    <div ref="root" :class="['toast', failed ? 'toast--error' : 'toast--success', { 'toast--leaving': leaving }]"
        :role="failed ? 'alert' : 'status'" @animationend.self="finishLeaving">
        <span class="toast__icon"><AppIcon :name="failed ? 'alert' : 'check'" /></span>
        <div v-if="toast.details.length" class="toast__body">
            <p>{{ toast.message }}</p>
            <ul>
                <li v-for="(detail, position) in toast.details" :key="position">{{ detail }}</li>
            </ul>
        </div>
        <p v-else class="toast__body">{{ toast.message }}</p>
        <button type="button" class="toast__close" aria-label="Dismiss message" @click="dismiss"><AppIcon name="close" /></button>
        <span v-if="!failed && !sticky" class="toast__timer" :style="{ animationDuration: `${readingTime}ms` }" @animationend.stop="dismiss" />
    </div>
</template>
