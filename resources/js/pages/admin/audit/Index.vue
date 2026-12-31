<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import AlertBox from '../../../components/AlertBox.vue';
import DataTable from '../../../components/DataTable.vue';
import EmptyState from '../../../components/EmptyState.vue';
import FilterPanel from '../../../components/FilterPanel.vue';
import PaginationNav from '../../../components/PaginationNav.vue';
import SelectField from '../../../components/SelectField.vue';
import TextField from '../../../components/TextField.vue';
import { hasFilters } from '../../../utils/hasFilters';
import { exactUtcDate } from '../../../utils/friendlyDate';
import { route } from '../../../routes';

defineProps({
    logs: { type: Object, required: true },
    filters: { type: [Object, Array], required: true },
    events: { type: Object, required: true },
});
</script>

<template>
    <AppLayout title="Audit log" description="Sign-ins, security changes and app activity. All times are in UTC.">
        <AlertBox>The actor is the account that was used. It does not prove who made the request. Some failed sign-ins have no actor.</AlertBox>

        <FilterPanel v-slot="{ form, errors }" :action="route('admin.audit.index')" :filters="filters" :fields="['event', 'client_id', 'actor', 'from', 'to']">
            <div class="field-row">
                <SelectField v-model="form.event" name="event" label="Action" placeholder="All actions" :options="events" :error="errors.event" />
                <TextField v-model="form.client_id" name="client_id" label="Application client ID" maxlength="36" :error="errors.client_id" />
            </div>
            <TextField v-model="form.actor" name="actor" label="User" help="Exact email address or user ID. Finds what this user did and what was done to them." maxlength="255" :error="errors.actor" />
            <div class="field-row">
                <TextField v-model="form.from" name="from" label="From date (UTC)" type="date" :error="errors.from" />
                <TextField v-model="form.to" name="to" label="Through date (UTC)" type="date" :error="errors.to" />
            </div>
        </FilterPanel>

        <EmptyState v-if="logs.data.length === 0">{{ hasFilters(filters) ? 'No events match your filters.' : 'No recorded events yet.' }}</EmptyState>
        <DataTable v-else class="table-card--pairs" label="Events" :columns="['#', 'Action', 'Time (UTC)', 'Actor', 'Target']">
            <tr v-for="(log, index) in logs.data" :key="log.id">
                <td class="table__number">{{ logs.from + index }}</td>
                <th scope="row" data-label="Action">{{ log.event }}<span class="table__sub">Event #{{ log.id }}</span><span v-for="detail in log.details" :key="detail" class="table__sub breakable">{{ detail }}</span></th>
                <td data-label="Time (UTC)">
                    <time :datetime="log.time">{{ exactUtcDate(log.time).day }}<span class="table__sub">{{ exactUtcDate(log.time).time }}</span></time>
                </td>
                <td data-label="Actor" class="table__long">
                    <template v-if="log.actor_name !== null">{{ log.actor_name }}<span class="table__sub">{{ log.actor_email }}</span><span class="table__sub">ID {{ log.actor_id }}</span></template>
                    <template v-else-if="log.actor_id !== null">Unavailable user (ID {{ log.actor_id }})</template>
                    <template v-else>No user recorded</template>
                    <span v-if="log.ip_address" class="table__sub">{{ log.ip_address }}</span><span v-if="log.browser" class="table__sub">{{ log.browser }}</span>
                </td>
                <td data-label="Target" class="table__long">
                    <template v-if="log.target_name !== null"><Link :href="route('admin.users.show', { user: log.target_id })">{{ log.target_name }}</Link><span class="table__sub">{{ log.target_email }}</span></template>
                    <template v-else-if="log.target_id !== null">Unavailable user (ID {{ log.target_id }})</template>
                    <Link v-if="log.client_exists" :href="route('admin.apps.show', { application: log.client_id })">{{ log.client_name }}</Link>
                    <template v-else-if="log.client_id !== null">Unavailable application · {{ log.client_id }}</template>
                    <template v-else-if="log.target_id === null">No target recorded</template>
                </td>
            </tr>
        </DataTable>
        <PaginationNav :paginator="logs" label="Audit log pages" />
    </AppLayout>
</template>
