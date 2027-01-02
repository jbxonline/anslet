<script>
    document.addEventListener('DOMContentLoaded', () => {
        if (!window.fetch) return;
        for (const directory of document.querySelectorAll('.direct-search')) {
            const form = directory.querySelector('form');
            const input = form.querySelector('input');
            const list = directory.querySelector('.direct-contacts');
            const summary = directory.closest('details')?.querySelector('summary');
            let timer, pending, rendered;

            function badge(count) {
                if (!summary) return;
                let badge = summary.querySelector('.count');
                if (!count) return badge?.remove();
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = 'count forum-alert';
                    summary.append(badge);
                }
                badge.textContent = count;
                badge.setAttribute('aria-label', count + ' unread direct messages');
            }

            async function refresh() {
                clearTimeout(timer);
                pending?.abort();
                const request = pending = new AbortController();
                const url = new URL(directory.dataset.url);
                const query = input.value.trim();
                if (query) url.searchParams.set('query', query);
                function failed() {
                    if (!request.signal.aborted && (query || !list.children.length)) {
                        rendered = null;
                        list.textContent = 'Could not load people. Try again.';
                    }
                }
                try {
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' }, cache: 'no-store', signal: request.signal,
                    });
                    if (request.signal.aborted) return;
                    if ([401, 403, 404].includes(response.status)) {
                        badge(0);
                        rendered = null;
                        list.textContent = 'People unavailable';
                        return;
                    }
                    if (!response.ok) return failed();
                    const { html, unread } = await response.json();
                    if (request.signal.aborted) return;
                    if (!query) badge(unread);
                    if (rendered === html) return;
                    rendered = html;
                    list.innerHTML = html;
                    for (const link of list.querySelectorAll('a')) {
                        if (link.pathname === location.pathname) link.setAttribute('aria-current', 'page');
                    }
                } catch {
                    failed();
                }
            }

            input.addEventListener('input', () => {
                pending?.abort();
                clearTimeout(timer);
                rendered = null;
                list.replaceChildren();
                timer = setTimeout(refresh, input.value.trim() ? 180 : 0);
            });
            form.addEventListener('submit', event => {
                event.preventDefault();
                refresh();
            });
            directory.addEventListener('keydown', event => {
                if (event.key === 'Escape' && input.value) {
                    event.preventDefault();
                    input.value = '';
                    input.focus();
                    list.replaceChildren();
                    rendered = null;
                    refresh();
                }
                if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
                const items = [input, ...list.querySelectorAll('a')];
                const next = items.indexOf(event.target) + (event.key === 'ArrowDown' ? 1 : -1);
                if (!items[next]) return;
                event.preventDefault();
                items[next].focus();
            });

            const recent = () => {
                if (!document.hidden && !input.value.trim() && !list.contains(document.activeElement)) refresh();
            };
            let change;
            document.addEventListener('anslet:direct', event => {
                if (event.detail !== directory.dataset.section || document.hidden) return;
                clearTimeout(change);
                change = setTimeout(async () => {
                    if (!input.value.trim() && !list.contains(document.activeElement)) return refresh();
                    // Keep the search and keyboard focus in place while updating the total.
                    if (!summary) return;
                    try {
                        const response = await fetch(directory.dataset.url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                        if (response.ok) badge((await response.json()).unread);
                    } catch {}
                }, 100);
            });
            document.addEventListener('visibilitychange', recent);
            setInterval(recent, 30000);
        }
    });
</script>
