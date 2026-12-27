<script>
    (() => {
        const timeline = document.querySelector('.timeline');
        const headers = { Accept: 'application/json' };
        timeline.addEventListener('submit', async event => {
            const form = event.target;
            if (!form.matches('.reactions') || !event.submitter || !window.fetch) return;
            event.preventDefault();
            if (form.ariaBusy === 'true') return;
            form.ariaBusy = 'true';
            const data = new FormData(form);
            data.set('reaction', event.submitter.value);
            const failed = () => {
                const error = document.createElement('span');
                error.className = 'error';
                error.setAttribute('role', 'alert');
                error.textContent = 'Could not confirm your reaction. Reload to check your access and try again.';
                form.replaceWith(error);
            };
            try {
                const response = await fetch(form.action, { method: 'POST', headers, body: data });
                if (!response.ok) return failed();
                const counts = await response.json();
                for (const button of form.querySelectorAll('button')) {
                    const reaction = counts[button.value];
                    button.setAttribute('aria-pressed', Number(reaction?.mine) === 1);
                    button.lastElementChild.textContent = reaction?.total || '';
                }
            } catch {
                failed();
            } finally {
                form.ariaBusy = 'false';
            }
        });

        @if (! $thread && $entries->onFirstPage())
            const latest = document.getElementById('new-updates');
            let checking = false;
            async function poll() {
                if (document.hidden || checking) return;
                checking = true;
                const url = new URL(timeline.dataset.url);
                url.searchParams.set('after', timeline.querySelector('[data-update]')?.dataset.update || '0');
                try {
                    const response = await fetch(url, { headers, cache: 'no-store' });
                    if ([401, 403, 404].includes(response.status)) {
                        timeline.textContent = 'This feed is no longer available.';
                        clearInterval(timer);
                        return;
                    }
                    if (!response.ok) return;
                    const { html } = await response.json();
                    if (!html) return;
                    if (timeline.matches(':focus-within') || scrollY > 100) {
                        // Leave the reader's position and keyboard focus intact.
                        latest.hidden = false;
                        clearInterval(timer);
                    } else {
                        timeline.innerHTML = html;
                    }
                } catch {
                    // Keep the last successful page until the next check.
                } finally {
                    checking = false;
                }
            }
            const timer = setInterval(poll, 10000);
        @endif
    })();
</script>
