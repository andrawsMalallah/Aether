<script setup>
import { computed } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import BaseButton from './BaseButton.vue';
import PagePanel from './PagePanel.vue';
import { firstMessage } from '../composables/fieldError';

/*
 * The filter form above an administration list. The filters live in the address, so a filtered
 * list can be bookmarked and reopened with Back. The slot receives "form" and "errors".
 */
const props = defineProps({
    action: { type: String, required: true },
    // The filters the server applied; those not in use are missing or null.
    filters: { type: [Object, Array], required: true },
    fields: { type: Array, required: true },
});

const form = useForm(Object.fromEntries(props.fields.map((field) => [field, props.filters[field] ?? ''])));
const page = usePage();
const errors = computed(() => page.props.errors);

function apply() {
    form.transform((values) => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== '')))
        // The page starts afresh with the applied filters, but keeps what was typed when it is refused.
        .get(props.action, { preserveState: 'errors' });
}
</script>

<template>
    <PagePanel>
        <form class="stack" @submit.prevent="apply">
            <slot :form="form" :errors="errors" />
            <p v-if="errors.page" class="field__error" role="alert">{{ firstMessage(errors.page) }}</p>
            <div class="actions">
                <BaseButton :processing="form.processing">Apply filters</BaseButton>
                <Link :href="action">Clear filters</Link>
            </div>
        </form>
    </PagePanel>
</template>
