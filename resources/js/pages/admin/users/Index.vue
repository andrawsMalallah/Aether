<script setup>
import AppLayout from '../../../layouts/AppLayout.vue';
import EmptyState from '../../../components/EmptyState.vue';
import FilterPanel from '../../../components/FilterPanel.vue';
import PagePanel from '../../../components/PagePanel.vue';
import PaginationNav from '../../../components/PaginationNav.vue';
import RecordItem from '../../../components/RecordItem.vue';
import SelectField from '../../../components/SelectField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import TextField from '../../../components/TextField.vue';
import { route } from '../../../routes';

defineProps({ users: { type: Object, required: true }, filters: { type: [Object, Array], required: true } });

const roles = { admin: 'Administrator', developer: 'Developer', user: 'User (neither role)' };
const verificationStates = { verified: 'Verified', unverified: 'Unverified' };
</script>

<template>
    <AppLayout title="Users" description="Review accounts and their registered applications." tabs="admin">
        <FilterPanel v-slot="{ form, errors }" :action="route('admin.users.index')" :filters="filters" :fields="['search', 'role', 'verification']">
            <TextField v-model="form.search" name="search" label="Search users" help="Part of a name or email address." maxlength="255" :error="errors.search" />
            <div class="field-row">
                <SelectField v-model="form.role" name="role" label="Role" placeholder="All roles" :options="roles" :error="errors.role" />
                <SelectField v-model="form.verification" name="verification" label="Email verification" placeholder="All accounts" :options="verificationStates" :error="errors.verification" />
            </div>
        </FilterPanel>

        <EmptyState v-if="users.data.length === 0">No users match your filters.</EmptyState>
        <PagePanel v-else>
            <ul class="records" aria-label="Users">
                <RecordItem v-for="user in users.data" :key="user.id" :title="user.name" :href="route('admin.users.show', { user: user.id })">
                    <template #badge><StatusBadge :status="user.verified ? 'Verified' : 'Unverified'" /></template>
                    <p class="record__meta">{{ user.email }} · {{ user.roles.join(', ') }}</p>
                </RecordItem>
            </ul>
        </PagePanel>
        <PaginationNav :paginator="users" label="User pages" />
    </AppLayout>
</template>
