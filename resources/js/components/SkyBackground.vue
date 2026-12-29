<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

const canvas = ref(null);
let stop = null;
let unmounted = false;

// The drawing code is only downloaded by the pages that show the sky.
onMounted(async () => {
    const { startSky } = await import('../sky');

    if (!unmounted) {
        stop = startSky(canvas.value);
    }
});
onBeforeUnmount(() => {
    unmounted = true;
    stop?.();
});
</script>

<template>
    <div class="sky">
        <canvas ref="canvas" class="sky__canvas" aria-hidden="true" />
        <slot />
    </div>
</template>
