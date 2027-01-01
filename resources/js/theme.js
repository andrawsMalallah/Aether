// Blocking script in <head> so the first paint has the right theme.
(function () {
    const storageKey = 'aether-theme';
    const root = document.documentElement;
    // The same as --page in tokens.css, which has not loaded yet when this runs.
    const barColours = { light: '#ffffff', dark: '#0a0f1c' };
    // The installed app on a phone. In light mode its bar is black: some phones keep white icons there, unreadable on white.
    const installedOnPhone = () => window.matchMedia('(display-mode: standalone) and (pointer: coarse)').matches;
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
        document.querySelector('meta[name="theme-color"]').content = theme === 'light' && installedOnPhone() ? '#000000' : barColours[theme];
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
