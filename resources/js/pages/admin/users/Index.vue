<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import AlertBox from '../../../components/AlertBox.vue';
import AppIcon from '../../../components/AppIcon.vue';
import BaseButton from '../../../components/BaseButton.vue';
import ConfirmDialog from '../../../components/ConfirmDialog.vue';
import DataTable from '../../../components/DataTable.vue';
import EmptyState from '../../../components/EmptyState.vue';
import FilterPanel from '../../../components/FilterPanel.vue';
import PaginationNav from '../../../components/PaginationNav.vue';
import SelectField from '../../../components/SelectField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import TextField from '../../../components/TextField.vue';
import SuspendUserText from '../../../components/SuspendUserText.vue';
import UserAvatar from '../../../components/UserAvatar.vue';
import { route } from '../../../routes';

defineProps({
    users: { type: Object, required: true },
    filters: { type: [Object, Array], required: true },
    // Whether people can create an account.
    registrationOpen: { type: Boolean, required: true },
});

const roles = { admin: 'Administrator', developer: 'Developer', user: 'User (neither role)' };
const verificationStates = { verified: 'Verified', unverified: 'Unverified', suspended: 'Suspended' };
</script>

<template>
    <AppLayout title="Users" description="Review accounts and their registered applications.">
        <template #action>
            <div class="actions">
                <BaseButton :href="route('admin.users.create')">Create account</BaseButton>
                <ConfirmDialog v-if="registrationOpen" :action="route('admin.registration.close')" title="Close sign-ups?" button="Close sign-ups" variant="secondary">
                    <p>Nobody can create a new account until you open sign-ups again. Everyone who already has an account can still sign in.</p>
                </ConfirmDialog>
                <ConfirmDialog v-else :action="route('admin.registration.open')" title="Open sign-ups?" button="Open sign-ups" variant="secondary">
                    <p>Everyone can create an account again.</p>
                </ConfirmDialog>
            </div>
        </template>

        <AlertBox v-if="!registrationOpen" tone="warning">Sign-ups are closed. Nobody can create an account on their own until you open them again.</AlertBox>
        <FilterPanel v-slot="{ form, errors }" :action="route('admin.users.index')" :filters="filters" :fields="['search', 'role', 'verification']">
            <TextField v-model="form.search" name="search" label="Search users" help="Part of a name or email address." maxlength="255" :error="errors.search" />
            <div class="field-row">
                <SelectField v-model="form.role" name="role" label="Role" placeholder="All roles" :options="roles" :error="errors.role" />
                <SelectField v-model="form.verification" name="verification" label="Status" placeholder="All accounts" :options="verificationStates" :error="errors.verification" />
            </div>
        </FilterPanel>

        <EmptyState v-if="users.data.length === 0">No users match your filters.</EmptyState>
        <DataTable v-else label="Users" :columns="['#', 'Name', 'Role', 'Status', 'Actions']">
            <tr v-for="(user, index) in users.data" :key="user.id">
                <td class="table__number">{{ users.from + index }}</td>
                <th scope="row" class="table__long">
                    <span class="table__name">
                        <!-- Decorative: the name stands right beside it. -->
                        <UserAvatar :name="user.name" :url="user.avatar_url" :size="36" />
                        <span>{{ user.name }}<span class="table__sub">{{ user.email }}</span></span>
                    </span>
                </th>
                <td data-label="Role">{{ user.roles.join(', ') }}</td>
                <td data-label="Status"><StatusBadge :status="user.suspended ? 'Suspended' : user.verified ? 'Verified' : 'Unverified'" /></td>
                <td data-label="Actions">
                    <div class="table__actions">
                        <Link class="icon-button tooltip-anchor" :href="route('admin.users.show', { user: user.id })" :aria-label="`View ${user.name}`">
                            <AppIcon name="view" /><span class="tooltip" aria-hidden="true">View</span>
                        </Link>
                        <ConfirmDialog v-if="user.canRestore" icon="power" variant="primary" button="Restore account" :label="`Restore ${user.name}`" :action="route('admin.users.restore', { user: user.id })" :title="`Restore ${user.name}?`">
                            <SuspendUserText restore :administrator="user.roles.includes('Administrator')" />
                        </ConfirmDialog>
                        <ConfirmDialog v-else-if="user.canSuspend" icon="power" button="Suspend account" :label="`Suspend ${user.name}`" :action="route('admin.users.suspend', { user: user.id })" :title="`Suspend ${user.name}?`" :phrase="user.name">
                            <SuspendUserText :administrator="user.roles.includes('Administrator')" />
                        </ConfirmDialog>
                        <button v-else type="button" class="icon-button tooltip-anchor" disabled :aria-label="`Suspend ${user.name}: not available`">
                            <AppIcon name="power" /><span class="tooltip" aria-hidden="true">Not available</span>
                        </button>
                    </div>
                </td>
            </tr>
        </DataTable>
        <PaginationNav :paginator="users" label="User pages" />
    </AppLayout>
</template>
