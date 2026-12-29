<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import AlertBox from '../../components/AlertBox.vue';
import EmptyState from '../../components/EmptyState.vue';
import FactItem from '../../components/FactItem.vue';
import FactList from '../../components/FactList.vue';
import FilterPanel from '../../components/FilterPanel.vue';
import PagePanel from '../../components/PagePanel.vue';
import PaginationNav from '../../components/PaginationNav.vue';
import RecordItem from '../../components/RecordItem.vue';
import SelectField from '../../components/SelectField.vue';
import TextField from '../../components/TextField.vue';
import { hasFilters } from '../../composables/hasFilters';
import { exactUtcDate } from '../../composables/friendlyDate';
import { route } from '../../routes';

defineProps({
    logs: { type: Object, required: true },
    filters: { type: [Object, Array], required: true },
    events: { type: Object, required: true },
});
</script>

<template>
    <AppLayout title="Audit log" description="Sign-ins, security changes and app activity. All times are in UTC." tabs="admin">
        <AlertBox>The user shown is the account involved. It does not prove who made the request. Some failed sign-ins have no user.</AlertBox>

        <FilterPanel v-slot="{ form, errors }" :action="route('admin.audit.index')" :filters="filters" :fields="['event', 'client_id', 'actor', 'from', 'to']">
            <div class="field-row">
                <SelectField v-model="form.event" name="event" label="Action" placeholder="All actions" :options="events" :error="errors.event" />
                <TextField v-model="form.client_id" name="client_id" label="Application client ID" maxlength="36" :error="errors.client_id" />
            </div>
            <TextField v-model="form.actor" name="actor" label="Actor" help="Exact email address or user ID." maxlength="255" :error="errors.actor" />
            <div class="field-row">
                <TextField v-model="form.from" name="from" label="From date (UTC)" type="date" :error="errors.from" />
                <TextField v-model="form.to" name="to" label="Through date (UTC)" type="date" :error="errors.to" />
            </div>
        </FilterPanel>

        <EmptyState v-if="logs.data.length === 0">{{ hasFilters(filters) ? 'No events match your filters.' : 'No recorded events yet.' }}</EmptyState>
        <PagePanel v-else>
            <ol class="records" aria-label="Events">
                <RecordItem v-for="log in logs.data" :key="log.id" :title="log.event">
                    <p class="record__meta"><time :datetime="log.time">{{ exactUtcDate(log.time) }}</time> · Event #{{ log.id }}</p>
                    <FactList columns>
                        <FactItem label="Actor">
                            <template v-if="log.actor_name !== null">{{ log.actor_name }} · {{ log.actor_email }} (ID {{ log.actor_id }})</template>
                            <template v-else-if="log.actor_id !== null">Unavailable user (ID {{ log.actor_id }})</template>
                            <template v-else>No user recorded</template>
                        </FactItem>
                        <FactItem label="Application">
                            <template v-if="log.client_exists"><Link :href="route('admin.apps.show', { application: log.client_id })">{{ log.client_name }}</Link> · {{ log.client_id }}</template>
                            <template v-else-if="log.client_id !== null">Unavailable application · {{ log.client_id }}</template>
                            <template v-else>No application recorded</template>
                        </FactItem>
                    </FactList>
                </RecordItem>
            </ol>
        </PagePanel>
        <PaginationNav :paginator="logs" label="Audit log pages" />
    </AppLayout>
</template>
