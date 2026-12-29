<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppMark from './AppMark.vue';
import BaseButton from './BaseButton.vue';
import ThemeToggle from './ThemeToggle.vue';
import { useSignOut } from '../composables/useSignOut';
import { route } from '../routes';

// "minimal" keeps only the brand and theme switch.
defineProps({ minimal: Boolean });

const page = usePage();
const { form: signOutForm, signOut } = useSignOut();
const section = computed(() => page.component.split('/')[0]);
const user = computed(() => page.props.auth?.user);
// Sections of the page that is already open need no visit to the server.
const onHomePage = computed(() => page.component === 'Home');
const current = (name) => (section.value === name ? 'page' : undefined);

const menuOpen = ref(false);
const menuButton = ref(null);
const header = ref(null);
let heightObserver = null;
const closesInstantly = ref(false);

function toggleMenu() {
    closesInstantly.value = false;
    menuOpen.value = !menuOpen.value;
}

function closeOnEscape(event) {
    if (event.key === 'Escape' && menuOpen.value) {
        closesInstantly.value = false;
        menuOpen.value = false;
        menuButton.value.focus();
    }
}

function closeAfterLink(event) {
    const link = event.target.closest('a');

    if (link) {
        // The open menu pushes the page down. A slow close would move the section the browser is scrolling to.
        closesInstantly.value = link.hash !== '';
        menuOpen.value = false;
    }
}

onMounted(() => {
    document.addEventListener('keydown', closeOnEscape);
    // The bar grows when the phone menu opens. The home page sky needs to know by how much, at every step.
    heightObserver = new ResizeObserver(() => {
        document.documentElement.style.setProperty('--header-height', `${header.value.offsetHeight}px`);
    });
    heightObserver.observe(header.value);
});
onBeforeUnmount(() => {
    document.removeEventListener('keydown', closeOnEscape);
    heightObserver?.disconnect();
});
</script>

<template>
    <header ref="header" :class="['site-header', { 'site-header--open': menuOpen, 'site-header--instant': closesInstantly }]">
        <Link class="brand" :href="route('home')" aria-label="Aether home">
            <AppMark />
            <span class="brand__wordmark">Aether</span>
        </Link>
        <nav v-if="!minimal" id="site-nav" class="site-nav" aria-label="Main" @click="closeAfterLink">
            <div class="site-nav__list">
                <template v-if="user">
                    <Link class="site-nav__link" :href="route('account.overview')" :aria-current="current('account')">Account</Link>
                    <Link class="site-nav__link" :href="route('account.developer')" :aria-current="current('developer')">Developer</Link>
                    <Link v-if="user.canAccessAdministration" class="site-nav__link" :href="route('admin.apps.index')" :aria-current="current('admin')">Administration</Link>
                    <form @submit.prevent="signOut">
                        <BaseButton variant="secondary" size="small" :processing="signOutForm.processing">Sign out</BaseButton>
                    </form>
                </template>
                <template v-else>
                    <component :is="onHomePage ? 'a' : Link" class="site-nav__link" :href="`${route('home')}#how`">How it works</component>
                    <!-- Its section is hidden on small screens too. -->
                    <component :is="onHomePage ? 'a' : Link" class="site-nav__link wide-only" :href="`${route('home')}#developers`">Developers</component>
                    <Link class="site-nav__link" :href="route('register')">Create an account</Link>
                    <BaseButton :href="route('login')" size="small">Sign in</BaseButton>
                </template>
            </div>
        </nav>
        <ThemeToggle />
        <button v-if="!minimal" ref="menuButton" type="button" class="icon-button menu-button" aria-controls="site-nav"
            :aria-expanded="menuOpen ? 'true' : 'false'" aria-label="Menu" @click="toggleMenu">
            <span class="menu-button__bars" aria-hidden="true" />
        </button>
    </header>
</template>
