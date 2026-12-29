/*
 * Loaded as a blocking script in <head> so the page is painted in the right theme from the start.
 * Follows the system setting until the person picks a theme; the pick is remembered in this browser.
 */
(function () {
    const storageKey = 'aether-theme';
    const root = document.documentElement;
    const systemDark = window.matchMedia('(prefers-color-scheme: dark)');

    function savedTheme() {
        try {
            const theme = window.localStorage.getItem(storageKey);

            return theme === 'light' || theme === 'dark' ? theme : null;
        } catch {
            // Storage can be blocked (private windows, strict settings); the system theme still works.
            return null;
        }
    }

    function labelToggles() {
        const label = root.dataset.theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode';
        document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
            button.setAttribute('aria-label', label);
            button.title = label;
        });
    }

    function apply(theme) {
        root.dataset.theme = theme;
        labelToggles();
    }

    const preferredTheme = () => savedTheme() ?? (systemDark.matches ? 'dark' : 'light');

    apply(preferredTheme());

    document.addEventListener('DOMContentLoaded', labelToggles);
    systemDark.addEventListener('change', () => apply(preferredTheme()));
    // Keeps other open tabs, and pages restored by the Back button, on the same theme.
    window.addEventListener('storage', (event) => {
        if (event.key === storageKey) {
            apply(preferredTheme());
        }
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            apply(preferredTheme());
        }
    });

    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-theme-toggle]')) {
            return;
        }

        const nextTheme = root.dataset.theme === 'dark' ? 'light' : 'dark';

        try {
            window.localStorage.setItem(storageKey, nextTheme);
        } catch {
            // The choice then lasts for this page only.
        }

        apply(nextTheme);
    });
})();
