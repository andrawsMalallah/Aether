<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import AlertBox from '../../../components/AlertBox.vue';
import CheckboxField from '../../../components/CheckboxField.vue';
import ConfirmDialog from '../../../components/ConfirmDialog.vue';
import EmptyState from '../../../components/EmptyState.vue';
import FactItem from '../../../components/FactItem.vue';
import FactList from '../../../components/FactList.vue';
import PagePanel from '../../../components/PagePanel.vue';
import PaginationNav from '../../../components/PaginationNav.vue';
import { firstMessage } from '../../../utils/fieldError';
import { route } from '../../../routes';

const props = defineProps({
    application: { type: Object, required: true },
    resources: { type: Object, required: true },
    scopes: { type: Object, required: true },
});

const form = useForm({ scopes: [], resources: [], confirm: true });
const approve = () => form.post(route('admin.apps.machine.approve', { application: props.application.id }));
</script>

<template>
    <AppLayout title="Approve Machine application">
        <PagePanel :title="application.name">
            <FactList columns>
                <FactItem label="Client ID">{{ application.id }}</FactItem>
                <FactItem label="Owner"><Link :href="route('admin.users.show', { user: application.owner_id })">User {{ application.owner_id }}</Link></FactItem>
                <FactItem label="Status">{{ application.status }}</FactItem>
            </FactList>
        </PagePanel>

        <AlertBox tone="warning">Approving turns this service on with the access you choose here. Its earlier access and tokens stop working. Choose only what it needs.</AlertBox>

        <EmptyState v-if="resources.data.length === 0">No APIs to choose from yet. Open the web app that is your API and choose “Turn on API access”. The app must be Live. <Link :href="route('admin.apps.index')" :data="{ type: 'web' }">Choose a web app</Link></EmptyState>
        <PagePanel v-else>
            <div class="stack">
                <fieldset class="fieldset">
                    <legend>API permissions</legend>
                    <CheckboxField v-for="(label, scope) in scopes" :key="scope" v-model="form.scopes" name="scopes[]" :value="scope">{{ label }} (<code>{{ scope }}</code>)</CheckboxField>
                    <p v-if="form.errors.scopes" class="field__error" role="alert">{{ firstMessage(form.errors.scopes) }}</p>
                </fieldset>
                <fieldset class="fieldset">
                    <legend>Resource APIs</legend>
                    <p class="muted">Nothing is chosen for you. Only what you choose on this page counts.</p>
                    <CheckboxField v-for="resource in resources.data" :key="resource.id" v-model="form.resources" name="resources[]" :value="resource.id">{{ resource.name }}<br><code>{{ resource.id }}</code></CheckboxField>
                    <p v-if="form.errors.resources" class="field__error" role="alert">{{ firstMessage(form.errors.resources) }}</p>
                </fieldset>
                <ConfirmDialog :title="`Approve ${application.name}?`" button="Approve and activate" variant="primary" :processing="form.processing" @confirm="approve">
                    <p>The service turns on with the access you chose. Its earlier access and tokens stop working.</p>
                </ConfirmDialog>
            </div>
        </PagePanel>
        <PaginationNav :paginator="resources" label="Resource API pages" />
    </AppLayout>
</template>
