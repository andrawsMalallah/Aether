/*
 * Loaded as a blocking script in <head> so the page is painted in the right theme from the start.
 * Follows the system setting until the person picks a theme; the pick is remembered in this browser.
 * The top bar's button and the Preferences page both change it through here.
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
            const tooltip = button.querySelector('.tooltip');
            if (tooltip) {
                tooltip.textContent = label;
            }
        });
    }

    function apply(theme) {
        root.dataset.theme = theme;
        labelToggles();
    }

    const systemTheme = () => (systemDark.matches ? 'dark' : 'light');
    const preferredTheme = () => savedTheme() ?? systemTheme();

    // "light" and "dark" are remembered in this browser; "system" forgets the pick, so the device leads again.
    function choose(choice) {
        try {
            if (choice === 'system') {
                window.localStorage.removeItem(storageKey);
            } else {
                window.localStorage.setItem(storageKey, choice);
            }
        } catch {
            // The choice then lasts for this page only.
        }

        apply(choice === 'system' ? systemTheme() : choice);
    }

    window.aetherTheme = { choice: () => savedTheme() ?? 'system', choose };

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

        choose(root.dataset.theme === 'dark' ? 'light' : 'dark');
    });
})();
