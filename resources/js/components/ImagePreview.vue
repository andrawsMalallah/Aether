<script setup>
import { ref, watch } from 'vue';

// Shows a chosen picture before it is uploaded. Until then, or if the file is not a picture, the slot is shown.
const props = defineProps({
    file: { type: File, default: null },
    label: { type: String, required: true },
    // The class of the saved picture, so the preview has the same shape.
    pictureClass: { type: String, default: 'app-logo' },
});

// Drawn larger than it appears, so it stays sharp on dense screens.
const SIZE = 240;
const canvas = ref(null);
const showsPicture = ref(false);

// A canvas needs no image address. The security policy blocks the "blob:" and "data:" addresses an <img> would need.
async function draw(file) {
    let picture = null;

    try {
        picture = file && await createImageBitmap(file);
    } catch {
        // Not a readable picture; preparePicture explains what is wrong when the form is saved.
    }

    // Another file may have been chosen, or the page left, while this one was being read.
    if (file !== props.file || !canvas.value) {
        return;
    }

    showsPicture.value = Boolean(picture);

    if (picture) {
        // The middle square is shown, the same part that a saved picture shows.
        const side = Math.min(picture.width, picture.height);
        const context = canvas.value.getContext('2d');
        context.clearRect(0, 0, SIZE, SIZE);
        context.drawImage(picture, (picture.width - side) / 2, (picture.height - side) / 2, side, side, 0, 0, SIZE, SIZE);
        picture.close();
    }
}

watch(() => props.file, draw);
</script>

<template>
    <canvas ref="canvas" :class="pictureClass" :hidden="!showsPicture" :width="SIZE" :height="SIZE" role="img" :aria-label="label" />
    <slot v-if="!showsPicture" />
</template>
