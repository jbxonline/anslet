<script>
    (() => {
        const timeline = document.querySelector('.timeline');
        const selected = timeline.querySelector('[aria-current=true]');
        if (selected) selected.scrollIntoView({ block: 'nearest' });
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
    })();
</script>
