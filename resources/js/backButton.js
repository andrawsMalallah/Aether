import { router } from '@inertiajs/vue3';
import { route } from './routes';

// Back and Forward ask the server again: the saved copy may be stale. Call this before Inertia starts.
// Only registration uses its copy, which holds nothing private.
export function askServerOnBack() {
    window.addEventListener('popstate', (event) => {
        // Moving within a page, such as "Skip to content", has nothing saved.
        if (event.state === null || window.location.pathname === route('register')) {
            return;
        }

        event.stopImmediatePropagation();
        const position = event.state.documentScrollPosition;
        router.visit(window.location.href, {
            replace: true,
            preserveScroll: true,
            onSuccess: (page) => {
                // Inertia keeps the old address when the answer equals the page already shown, such as sign-in twice.
                if (window.location.pathname + window.location.search !== page.url) {
                    window.history.replaceState(window.history.state, '', page.url);
                }

                restorePosition(position);
            },
        });
    }, { capture: true });
}

/**
 * The same for coming Back from a page outside Inertia, where the server has just sent a fresh page.
 * Only pages for guests keep their saved copy, because it holds what was typed into the registration form.
 *
 * @returns {() => void} Call it when the page is visible.
 */
export function preferFreshPage() {
    const page = JSON.parse(document.querySelector('script[data-page]').textContent);
    const cameBack = window.performance.getEntriesByType('navigation')[0]?.type === 'back_forward';

    if (!cameBack || (!page.clearHistory && !page.props.auth?.user)) {
        return () => {};
    }

    const position = window.history.state?.documentScrollPosition;
    window.history.replaceState(null, '');

    return () => restorePosition(position);
}

function restorePosition(position) {
    if (position) {
        window.requestAnimationFrame(() => window.scrollTo(position.left, position.top));
    }
}
