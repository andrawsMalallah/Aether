<script setup>
import AppLayout from '../../../layouts/AppLayout.vue';
import ApplicationLogo from '../../../components/ApplicationLogo.vue';
import EmptyState from '../../../components/EmptyState.vue';
import FilterPanel from '../../../components/FilterPanel.vue';
import PagePanel from '../../../components/PagePanel.vue';
import PaginationNav from '../../../components/PaginationNav.vue';
import RecordItem from '../../../components/RecordItem.vue';
import SelectField from '../../../components/SelectField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import TextField from '../../../components/TextField.vue';
import { hasFilters } from '../../../composables/hasFilters';
import { route } from '../../../routes';

defineProps({ applications: { type: Object, required: true }, filters: { type: [Object, Array], required: true } });

const statuses = { testing: 'Testing', live: 'Live', suspended: 'Suspended', revoked: 'Revoked' };
const applicationTypes = { web: 'Web', spa: 'SPA', mobile: 'Mobile', m2m: 'M2M' };
</script>

<template>
    <AppLayout title="Administration" heading="Applications" description="Review registered applications and suspend access when needed." tabs="admin">
        <FilterPanel v-slot="{ form, errors }" :action="route('admin.apps.index')" :filters="filters" :fields="['search', 'status', 'type']">
            <TextField v-model="form.search" name="search" label="Search applications" help="Part of an application name or an exact client ID." maxlength="255" :error="errors.search" />
            <div class="field-row">
                <SelectField v-model="form.status" name="status" label="Status" placeholder="All statuses" :options="statuses" :error="errors.status" />
                <SelectField v-model="form.type" name="type" label="Application type" placeholder="All types" :options="applicationTypes" :error="errors.type" />
            </div>
        </FilterPanel>

        <EmptyState v-if="applications.data.length === 0">{{ hasFilters(filters) ? 'No applications match your filters.' : 'No applications yet.' }}</EmptyState>
        <PagePanel v-else>
            <ul class="records" aria-label="Applications">
                <RecordItem v-for="application in applications.data" :key="application.id" :title="application.name" :href="route('admin.apps.show', { application: application.id })">
                    <template #media><ApplicationLogo :name="application.name" :url="application.logo_url" /></template>
                    <template #badge><StatusBadge :status="application.status" /></template>
                    <p class="record__meta">{{ application.type }}</p>
                </RecordItem>
            </ul>
        </PagePanel>
        <PaginationNav :paginator="applications" label="Application pages" />
    </AppLayout>
</template>
