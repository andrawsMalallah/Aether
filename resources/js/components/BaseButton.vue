<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    variant: { type: String, default: 'primary' },
    size: { type: String, default: null },
    type: { type: String, default: 'submit' },
    href: { type: String, default: null },
    // For downloads, other sites and places on the same page, which need a normal link.
    external: Boolean,
    processing: Boolean,
});

const classes = computed(() => ['button', `button--${props.variant}`, props.size && `button--${props.size}`]);
</script>

<template>
    <a v-if="href && external" :href="href" :class="classes"><slot /></a>
    <Link v-else-if="href" :href="href" :class="classes"><slot /></Link>
    <button v-else :type="type" :class="classes" :disabled="processing">
        <template v-if="processing">Processing…</template>
        <slot v-else />
    </button>
</template>
