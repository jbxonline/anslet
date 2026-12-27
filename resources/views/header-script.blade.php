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

        document.addEventListener('DOMContentLoaded', () => {
            const bell = document.getElementById('notification-bell');
            if (!bell || !window.fetch) return;
            const badge = bell.querySelector('span');
            /** @type {HTMLElement} */
            const menu = document.getElementById('notifications');
            const list = document.getElementById('notification-list');
            let pending;

            async function refresh(page) {
                if (document.hidden) return;
                const failed = () => {
                    if (page) list.textContent = 'Could not load notifications. Reopen to retry.';
                };
                pending?.abort();
                pending = new AbortController();
                const url = new URL(menu.dataset.url);
                if (page) url.searchParams.set('page', page);
                try {
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' }, cache: 'no-store', signal: pending.signal
                    });
                    if (!response.ok) return failed();
                    const { unread, html } = await response.json();
                    bell.setAttribute('aria-label', 'Notifications, ' + unread + ' unread');
                    badge.hidden = !unread;
                    badge.textContent = unread > 99 ? '99+' : unread;
                    if (page) {
                        list.innerHTML = html;
                        menu.scrollTop = 0;
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') failed();
                }
            }

            menu.addEventListener('toggle', () => {
                if (menu.matches(':popover-open')) refresh(1);
            });
            list.addEventListener('click', event => {
                if (event.target.dataset.page) refresh(event.target.dataset.page);
            });
            document.addEventListener('visibilitychange', () => refresh(menu.matches(':popover-open') ? 1 : null));
            setInterval(() => {
                if (!menu.matches(':popover-open')) refresh();
            }, 30000);
        });
    })();
</script>
