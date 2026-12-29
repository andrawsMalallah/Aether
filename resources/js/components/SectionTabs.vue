<script setup>
import { onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { route } from '../routes';

const props = defineProps({ section: { type: String, required: true } });

// Each tab lists the pages it stands for; a trailing slash means a whole folder.
const sections = {
    account: {
        label: 'Account sections',
        tabs: [
            ['account.overview', 'Overview', ['account/Overview']],
            ['account.profile', 'Profile', ['account/Profile']],
            ['account.security', 'Security', ['account/Security']],
            ['account.sessions.index', 'Sessions', ['account/Sessions']],
            ['account.connected-apps.index', 'Connected apps', ['account/ConnectedApps']],
            ['account.export.index', 'Your data', ['account/Export', 'account/Deletion']],
        ],
    },
    admin: {
        label: 'Administration sections',
        tabs: [
            ['admin.apps.index', 'Applications', ['admin/apps/']],
            ['admin.users.index', 'Users', ['admin/users/']],
            ['admin.audit.index', 'Audit log', ['admin/Audit']],
        ],
    },
};
const { label, tabs } = sections[props.section];
const { component } = usePage();
const isCurrent = (pages) => pages.some((name) => (name.endsWith('/') ? component.startsWith(name) : component === name));
const strip = ref(null);

// On narrow screens the tabs scroll sideways; start with the current one in view.
// Waits for the web font, which changes how wide each tab is.
onMounted(async () => {
    await document.fonts.ready;
    const current = strip.value?.querySelector('[aria-current="page"]');

    if (current) {
        // Only the strip is moved: scrollIntoView() would also shift the page.
        strip.value.scrollLeft = current.offsetLeft - (strip.value.clientWidth - current.offsetWidth) / 2;
    }
});
</script>

<template>
    <nav ref="strip" class="tabs" :aria-label="label">
        <Link v-for="[routeName, tabLabel, pages] in tabs" :key="routeName" :href="route(routeName)" :aria-current="isCurrent(pages) ? 'page' : undefined">{{ tabLabel }}</Link>
    </nav>
</template>
