<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppIcon from './AppIcon.vue';
import AppMark from './AppMark.vue';
import { useSignOut } from '../composables/useSignOut';
import { route } from '../routes';
import { initials } from '../utils/initials';

// The navigation of signed-in pages. "open" only matters on a phone, where the sidebar slides over the page.
const props = defineProps({ open: Boolean });
const emit = defineEmits(['update:open']);

const page = usePage();
const { form: signOutForm, signOut } = useSignOut();
const user = computed(() => page.props.auth.user);
const userInitials = computed(() => initials(user.value.name));

// Each link lists the pages it stands for; a trailing slash means a whole folder. Overview stands alone, above the areas.
const overviewPages = ['Overview'];
const areas = computed(() => [
    {
        name: 'privacy',
        label: 'Privacy & security',
        icon: 'shield',
        links: [
            ['account.security', '2FA', ['security/TwoFactor']],
            ['account.sessions.index', 'Sessions', ['security/Sessions']],
            ['account.connected-apps.index', 'Connected apps', ['security/ConnectedApps']],
            ['account.export.index', 'Your data', ['security/YourData', 'security/Deletion']],
        ],
    },
    { name: 'developer', label: 'Developer', icon: 'code', links: [['account.developer', 'My apps', ['developer/']]] },
    ...(user.value.canAccessAdministration ? [{
        name: 'admin',
        label: 'Administration',
        icon: 'people',
        links: [
            ['admin.apps.index', 'Applications', ['admin/apps/']],
            ['admin.users.index', 'Users', ['admin/users/']],
            ['admin.audit.index', 'Audit log', ['admin/audit/Index']],
        ],
    }] : []),
    {
        name: 'settings',
        label: 'Settings',
        icon: 'sliders',
        links: [
            ['account.profile', 'Profile', ['settings/Profile']],
            ['account.preferences', 'Preferences', ['settings/Preferences']],
        ],
    },
]);
const isCurrent = (pages) => pages.some((name) => (name.endsWith('/') ? page.component.startsWith(name) : page.component === name));

// The area holding the page that is showing starts open; the others open when asked.
const openAreas = reactive(new Set(areas.value.filter((area) => area.links.some(([, , pages]) => isCurrent(pages))).map((area) => area.name)));
const toggleArea = (name) => (openAreas.has(name) ? openAreas.delete(name) : openAreas.add(name));

const sidebar = ref(null);
const menuButton = ref(null);
const phone = window.matchMedia('(max-width: 780px)');
const close = () => emit('update:open', false);

async function closeAndReturn() {
    close();
    // The bar with the button takes focus again only once the menu has closed.
    await nextTick();
    menuButton.value.focus();
}

function closeOnEscape(event) {
    if (event.key === 'Escape' && props.open) {
        closeAndReturn();
    }
}

function closeAfterLink(event) {
    if (event.target.closest('a')) {
        close();
    }
}

watch(() => props.open, async (isOpen) => {
    if (isOpen) {
        await nextTick();
        sidebar.value.querySelector('a').focus();
    }
});

onMounted(() => {
    document.addEventListener('keydown', closeOnEscape);
    // A window widened while the menu is open must not leave the page unusable.
    phone.addEventListener('change', close);
});
onBeforeUnmount(() => {
    document.removeEventListener('keydown', closeOnEscape);
    phone.removeEventListener('change', close);
    close();
});
</script>

<template>
    <div class="sidebar-bar" :inert="open">
        <Link class="brand" :href="route('home')" aria-label="Aether home">
            <AppMark />
            <span class="brand__wordmark">Aether</span>
        </Link>
        <button ref="menuButton" type="button" class="icon-button menu-button" aria-controls="sidebar" :aria-expanded="open ? 'true' : 'false'"
            aria-label="Menu" @click="emit('update:open', true)">
            <span class="menu-button__bars" aria-hidden="true" />
        </button>
    </div>
    <div v-if="open" class="sidebar-backdrop" aria-hidden="true" @click="closeAndReturn" />
    <aside id="sidebar" ref="sidebar" :class="['sidebar', { 'sidebar--open': open }]" @click="closeAfterLink">
        <Link class="brand" :href="route('home')" aria-label="Aether home">
            <AppMark />
            <span class="brand__wordmark">Aether</span>
        </Link>
        <nav class="sidebar__nav" aria-label="Main">
            <Link class="sidebar__item sidebar__top" :href="route('account.overview')" :aria-current="isCurrent(overviewPages) ? 'page' : undefined">
                <AppIcon name="home" />
                <span>Overview</span>
            </Link>
            <div v-for="area in areas" :key="area.name">
                <button type="button" class="sidebar__item sidebar__toggle" :aria-expanded="openAreas.has(area.name) ? 'true' : 'false'"
                    :aria-controls="`sidebar-${area.name}`" @click="toggleArea(area.name)">
                    <AppIcon :name="area.icon" />
                    <span>{{ area.label }}</span>
                    <AppIcon name="down" />
                </button>
                <ul :id="`sidebar-${area.name}`" class="sidebar__links" :hidden="!openAreas.has(area.name)">
                    <li v-for="[routeName, linkLabel, pages] in area.links" :key="routeName">
                        <Link class="sidebar__item" :href="route(routeName)" :aria-current="isCurrent(pages) ? 'page' : undefined">{{ linkLabel }}</Link>
                    </li>
                </ul>
            </div>
        </nav>
        <div class="sidebar__account">
            <p class="sidebar__person">
                <img v-if="user.avatarUrl" class="sidebar__face" :src="user.avatarUrl" alt="Your profile photo" width="36" height="36">
                <span v-else class="sidebar__face sidebar__face--initials" aria-hidden="true">{{ userInitials }}</span>
                <span class="sidebar__name">{{ user.name }}</span>
            </p>
            <form @submit.prevent="signOut">
                <button type="submit" class="icon-button sidebar__sign-out tooltip-anchor" aria-label="Sign out" :disabled="signOutForm.processing">
                    <AppIcon name="signOut" />
                    <span class="tooltip" aria-hidden="true">Sign out</span>
                </button>
            </form>
        </div>
    </aside>
</template>
