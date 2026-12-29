import '../css/app.css';
import { createApp, h, nextTick } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { askServerOnBack, preferFreshPage } from './backButton';
import { clearToasts, showErrors, showStatus, showToast } from './composables/useToasts';

// Bundles the icon so app.blade.php can find it in the Vite manifest.
import.meta.glob(['../images/favicon.svg'], { eager: true, query: '?url', import: 'default' });

const pages = import.meta.glob('./pages/**/*.vue');
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

/** Screen readers and keyboards continue at the new page instead of the link that was left behind. */
async function focusHeading() {
    await nextTick();
    const main = document.getElementById('main-content');

    if (!main || main.contains(document.activeElement)) {
        return;
    }

    const heading = main.querySelector('h1');
    heading?.setAttribute('tabindex', '-1');
    heading?.focus({ preventScroll: true });
}

let currentComponent = null;
let lastVisit = null;

router.on('start', (event) => {
    lastVisit = event.detail.visit;
    clearToasts();
});
router.on('flash', (event) => showStatus(event.detail.flash.status));
router.on('error', (event) => showErrors(event.detail.errors));
// Both are needed: "navigate" skips pages that keep the address, "success" skips the first page.
['navigate', 'success'].forEach((name) => router.on(name, (event) => {
    const { component } = event.detail.page;

    if (currentComponent !== null && currentComponent !== component) {
        focusHeading();
    }

    currentComponent = component;
}));

router.on('httpException', (event) => {
    const { headers, status } = event.detail.response;

    // Aether's own error page: Inertia shows it like any other page.
    if (headers['x-inertia']) {
        return;
    }

    event.preventDefault();

    if (lastVisit?.method === 'get') {
        // Something that is not a page, such as a download: open it normally.
        window.location.assign(lastVisit.url.href);
    } else if (status >= 400) {
        // A proxy or the web server refused the form before Aether saw it. Keep what was typed.
        showToast(status >= 500
            ? 'Aether cannot complete this request right now. Try again later.'
            : 'Aether could not accept this request. Check it and try again.', { tone: 'error' });
    } else {
        window.location.reload();
    }
});
router.on('networkError', (event) => {
    event.preventDefault();
    showToast('Aether could not be reached. Check your connection and try again.', { tone: 'error' });
});

askServerOnBack();
const showOldPosition = preferFreshPage();

createInertiaApp({
    title: (title) => `${title} · Aether`,
    resolve: async (name) => (await pages[`./pages/${name}.vue`]()).default,
    // The security policy forbids injected styles, so the bar is styled in components.css.
    progress: { includeCSS: false, showSpinner: false, popover: false },
    defaults: {
        visitOptions: (href, options) => ({
            // Tells the server where a refused form belongs (see HandleInertiaRequests).
            headers: { ...options.headers, 'X-Aether-Page': window.location.pathname + window.location.search },
            viewTransition: !reducedMotion.matches && (options.method ?? 'get') === 'get',
        }),
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
        showErrors(props.initialPage.props.errors);
        // The page data has been read; do not leave a copy in the document.
        document.querySelector('script[data-page]').textContent = '';
    },
}).then(showOldPosition);
