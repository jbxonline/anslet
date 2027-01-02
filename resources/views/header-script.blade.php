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
            if (target.matches?.('.avatar img, .brand img')) target.remove();
        }, true);

        document.addEventListener('DOMContentLoaded', () => {
            function revealCurrentSection() {
                const current = document.querySelector('.section-menu [aria-current]');
                const collapsed = current?.closest('details:not([open])');
                (collapsed?.querySelector('summary') || current)?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            }
            revealCurrentSection();
            document.getElementById('section-menu-toggle')?.addEventListener('click', () => requestAnimationFrame(revealCurrentSection));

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

        document.addEventListener('keydown', event => {
            const target = event.target;
            if (!(target instanceof HTMLElement)) return;
            const topic = target.closest('.topic-settings');
            if (topic?.open && event.key === 'Escape') {
                topic.open = false;
                topic.querySelector('summary').focus();
                return;
            }
            if (event.defaultPrevented || target.matches('input') || !['ArrowUp', 'ArrowDown', 'Home', 'End'].includes(event.key)) return;
            const menu = topic || target.popoverTargetElement || target.closest('#account-menu, #notifications');
            if (!menu) return;
            if (topic) topic.open = true;
            else if (!menu.matches(':popover-open')) menu.showPopover({ source: target });
            const items = [...menu.querySelectorAll('a[href], button:enabled, input:checked')];
            if (!items.length) return;
            event.preventDefault();
            const index = items.indexOf(target);
            const last = items.length - 1;
            if (event.key === 'Home') items[0].focus();
            if (event.key === 'End') items[last].focus();
            if (event.key === 'ArrowDown') items[index === last ? 0 : index + 1].focus();
            if (event.key === 'ArrowUp') items[index <= 0 ? last : index - 1].focus();
        });
        for (const type of ['pointerdown', 'focusin']) {
            document.addEventListener(type, ({ target }) => {
                const topic = document.querySelector('.topic-settings[open]');
                if (topic && !topic.contains(target)) topic.open = false;
            });
        }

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
