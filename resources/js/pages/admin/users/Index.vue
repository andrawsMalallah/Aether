<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import AppIcon from '../../../components/AppIcon.vue';
import DataTable from '../../../components/DataTable.vue';
import EmptyState from '../../../components/EmptyState.vue';
import FilterPanel from '../../../components/FilterPanel.vue';
import PaginationNav from '../../../components/PaginationNav.vue';
import SelectField from '../../../components/SelectField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import TextField from '../../../components/TextField.vue';
import { initials } from '../../../utils/initials';
import { route } from '../../../routes';

defineProps({ users: { type: Object, required: true }, filters: { type: [Object, Array], required: true } });

const roles = { admin: 'Administrator', developer: 'Developer', user: 'User (neither role)' };
const verificationStates = { verified: 'Verified', unverified: 'Unverified' };
</script>

<template>
    <AppLayout title="Users" description="Review accounts and their registered applications.">
        <FilterPanel v-slot="{ form, errors }" :action="route('admin.users.index')" :filters="filters" :fields="['search', 'role', 'verification']">
            <TextField v-model="form.search" name="search" label="Search users" help="Part of a name or email address." maxlength="255" :error="errors.search" />
            <div class="field-row">
                <SelectField v-model="form.role" name="role" label="Role" placeholder="All roles" :options="roles" :error="errors.role" />
                <SelectField v-model="form.verification" name="verification" label="Email verification" placeholder="All accounts" :options="verificationStates" :error="errors.verification" />
            </div>
        </FilterPanel>

        <EmptyState v-if="users.data.length === 0">No users match your filters.</EmptyState>
        <DataTable v-else label="Users" :columns="['#', 'Name', 'Role', 'Status', 'Actions']">
            <tr v-for="(user, index) in users.data" :key="user.id">
                <td class="table__number">{{ users.from + index }}</td>
                <th scope="row" class="table__long">
                    <span class="table__name">
                        <!-- Decorative: the name stands right beside it. -->
                        <img v-if="user.avatar_url" class="avatar" :src="user.avatar_url" alt="" width="36" height="36">
                        <span v-else class="avatar avatar--initials" aria-hidden="true">{{ initials(user.name) }}</span>
                        <span>{{ user.name }}<span class="table__sub">{{ user.email }}</span></span>
                    </span>
                </th>
                <td data-label="Role">{{ user.roles.join(', ') }}</td>
                <td data-label="Status"><StatusBadge :status="user.verified ? 'Verified' : 'Unverified'" /></td>
                <td data-label="Actions">
                    <div class="table__actions">
                        <Link class="icon-button tooltip-anchor" :href="route('admin.users.show', { user: user.id })" :aria-label="`View ${user.name}`">
                            <AppIcon name="view" /><span class="tooltip" aria-hidden="true">View</span>
                        </Link>
                        <!-- Shown ahead of the feature: turning an account off is planned in guide/plan-account-deactivation.md. -->
                        <button type="button" class="icon-button icon-button--danger tooltip-anchor" aria-disabled="true" :aria-label="`Deactivate ${user.name}: not set up yet`">
                            <AppIcon name="power" /><span class="tooltip" aria-hidden="true">Deactivate (coming later)</span>
                        </button>
                    </div>
                </td>
            </tr>
        </DataTable>
        <PaginationNav :paginator="users" label="User pages" />
    </AppLayout>
</template>
