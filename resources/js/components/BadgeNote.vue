<script setup>
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import StatusBadge from './StatusBadge.vue';

// A status that explains itself: point at it with a mouse, or press it on a phone or keyboard.
defineProps({ status: { type: String, required: true }, note: { type: String, required: true } });

const noteId = useId();
const root = ref(null);
const hovered = ref(false);
const pressed = ref(false);
const open = computed(() => hovered.value || pressed.value);

// A tap also reports a pointer entering, which would keep the note open after the second tap.
function enter(event) {
    hovered.value = event.pointerType === 'mouse';
}

function close() {
    hovered.value = false;
    pressed.value = false;
}

function closeFromOutside(event) {
    if (!root.value.contains(event.target)) {
        close();
    }
}

onMounted(() => document.addEventListener('pointerdown', closeFromOutside));
onBeforeUnmount(() => document.removeEventListener('pointerdown', closeFromOutside));
</script>

<template>
    <span ref="root" class="badge-note" @pointerenter="enter" @pointerleave="hovered = false" @keydown.esc="close">
        <button type="button" class="badge-note__button" :aria-expanded="open" :aria-describedby="noteId" @click="pressed = !pressed" @blur="pressed = false">
            <StatusBadge :status="status" />
        </button>
        <span :id="noteId" class="badge-note__bubble" role="tooltip" :hidden="!open"><span>{{ note }}</span></span>
    </span>
</template>
