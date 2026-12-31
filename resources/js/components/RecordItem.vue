<script setup>
import { Link } from '@inertiajs/vue3';

// One row in a list. Slots: "media" (logo), "badge" beside the title, "side" for actions.
defineProps({
    title: { type: String, required: true },
    href: { type: String, default: null },
    level: { type: Number, default: 2 },
});
</script>

<template>
    <li class="record">
        <slot name="media" />
        <div class="record__main">
            <component :is="`h${level}`" class="record__title">
                <Link v-if="href" :href="href">{{ title }}</Link>
                <span v-else>{{ title }}</span>
                <slot name="badge" />
            </component>
            <slot />
        </div>
        <div v-if="$slots.side" class="record__side"><slot name="side" /></div>
    </li>
</template>
