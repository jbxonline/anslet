<script>
    (() => {
        // Match Flux so moving between Anslet and the host preserves appearance.
        const key = 'flux.appearance';
        /** @type {HTMLHtmlElement} */
        const root = document.documentElement;
        try {
            const saved = localStorage.getItem(key);
            if (saved === 'light' || saved === 'dark') root.style.colorScheme = saved;
        } catch {
            // Storage may be disabled. The default follows the system.
        }

        document.addEventListener('error', ({ target }) => {
            if (target.matches?.('.avatar img')) target.remove();
        }, true);

        document.addEventListener('DOMContentLoaded', () => {
            document.querySelector('.section-menu [aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });

            const themes = document.querySelector('#account-menu .theme');
            if (!themes) return;

            const selected = root.style.colorScheme || 'system';
            themes.querySelector(`input[value="${selected}"]`).checked = true;
            themes.addEventListener('change', ({ target }) => {
                const system = target.value === 'system';
                root.style.colorScheme = system ? '' : target.value;
                try {
                    if (system) localStorage.removeItem(key);
                    else localStorage.setItem(key, target.value);
                } catch {
                    // Keep the selection for this page.
                }
            });
        });
    })();
</script>
