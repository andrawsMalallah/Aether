<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import AppIcon from '../../../components/AppIcon.vue';
import ApplicationLogo from '../../../components/ApplicationLogo.vue';
import ConfirmDialog from '../../../components/ConfirmDialog.vue';
import DataTable from '../../../components/DataTable.vue';
import EmptyState from '../../../components/EmptyState.vue';
import FilterPanel from '../../../components/FilterPanel.vue';
import PaginationNav from '../../../components/PaginationNav.vue';
import SelectField from '../../../components/SelectField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import TextField from '../../../components/TextField.vue';
import { hasFilters } from '../../../utils/hasFilters';
import { route } from '../../../routes';

defineProps({ applications: { type: Object, required: true }, filters: { type: [Object, Array], required: true } });

const statuses = { testing: 'Testing', live: 'Live', suspended: 'Suspended', revoked: 'Revoked' };
const applicationTypes = { web: 'Web', spa: 'SPA', mobile: 'Mobile', m2m: 'M2M' };
const verifications = { unverified: 'Unverified', verified: 'Verified' };
</script>

<template>
    <AppLayout title="Administration" heading="Applications" description="Review registered applications and suspend access when needed.">
        <FilterPanel v-slot="{ form, errors }" :action="route('admin.apps.index')" :filters="filters" :fields="['search', 'status', 'type', 'verification']">
            <TextField v-model="form.search" name="search" label="Search applications" help="Part of an application name or an exact client ID." maxlength="255" :error="errors.search" />
            <div class="field-row">
                <SelectField v-model="form.status" name="status" label="Status" placeholder="All statuses" :options="statuses" :error="errors.status" />
                <SelectField v-model="form.type" name="type" label="Application type" placeholder="All types" :options="applicationTypes" :error="errors.type" />
                <SelectField v-model="form.verification" name="verification" label="Verification" placeholder="All" :options="verifications" :error="errors.verification" />
            </div>
        </FilterPanel>

        <EmptyState v-if="applications.data.length === 0">{{ hasFilters(filters) ? 'No applications match your filters.' : 'No applications yet.' }}</EmptyState>
        <DataTable v-else label="Applications" :columns="['#', 'Application', 'Type', 'Status', 'Actions']">
            <tr v-for="(application, index) in applications.data" :key="application.id">
                <td class="table__number">{{ applications.from + index }}</td>
                <th scope="row">
                    <span class="table__name">
                        <ApplicationLogo :name="application.name" :url="application.logo_url" />
                        <span>{{ application.name }}<span class="table__sub">{{ application.owner ?? 'No owner' }}</span></span>
                    </span>
                </th>
                <td data-label="Type">{{ application.type }}</td>
                <td data-label="Status"><StatusBadge :status="application.status" /></td>
                <td data-label="Actions">
                    <!-- An action that cannot be used keeps its place, so the icons line up from row to row. -->
                    <div class="table__actions">
                        <Link class="icon-button tooltip-anchor" :href="route('admin.apps.show', { application: application.id })" :aria-label="`View ${application.name}`">
                            <AppIcon name="view" /><span class="tooltip" aria-hidden="true">View</span>
                        </Link>
                        <ConfirmDialog v-if="application.canRevokeTokens" icon="revoke" variant="secondary" button="Revoke tokens" :label="`Revoke the tokens of ${application.name}`" :action="route('admin.apps.tokens.revoke', { application: application.id })" :title="`Revoke the tokens of ${application.name}?`" :phrase="application.name">
                            <p>The app's current access and any sign-ins in progress end now. Its settings and client secret stay the same. People already signed in to the app may stay signed in there.</p>
                            <p>The app can still get new access. To stop that too, open it and suspend it instead.</p>
                        </ConfirmDialog>
                        <button v-else type="button" class="icon-button tooltip-anchor" disabled :aria-label="`Revoke the tokens of ${application.name}: not available`">
                            <AppIcon name="revoke" /><span class="tooltip" aria-hidden="true">Not available</span>
                        </button>
                        <ConfirmDialog v-if="application.canDelete" icon="trash" method="delete" button="Delete application" :label="`Delete ${application.name}`" :action="route('admin.apps.destroy', { application: application.id })" :title="`Delete ${application.name}?`" :phrase="application.name">
                            <p>Its keys stop working and nobody can sign in with it any more. This cannot be undone. Aether keeps its record and history.</p>
                        </ConfirmDialog>
                        <button v-else type="button" class="icon-button tooltip-anchor" disabled :aria-label="`Delete ${application.name}: not available`">
                            <AppIcon name="trash" /><span class="tooltip" aria-hidden="true">Not available</span>
                        </button>
                    </div>
                </td>
            </tr>
        </DataTable>
        <PaginationNav :paginator="applications" label="Application pages" />
    </AppLayout>
</template>
