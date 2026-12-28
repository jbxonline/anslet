<script>
    (() => {
        const timeline = document.querySelector('.timeline');
        const selected = timeline.querySelector('[aria-current=true]');
        if (selected) selected.scrollIntoView({ block: 'nearest' });
        const headers = { Accept: 'application/json' };
        function update(form, counts) {
            for (const button of form.querySelectorAll('button')) {
                const reaction = counts[button.value];
                button.setAttribute('aria-pressed', Number(reaction?.mine) === 1);
                button.lastElementChild.textContent = reaction?.total || '';
            }
        }

        timeline.addEventListener('anslet:activity', ({ detail }) => {
            for (const [id, count] of Object.entries(detail.replies)) {
                const post = document.getElementById('update-' + id);
                const replies = post?.querySelector('.reply-count');
                if (replies) replies.textContent = count === 0 ? 'Reply in thread' : count === 1 ? '1 reply' : count + ' replies';
                const form = post?.querySelector('form.reactions');
                if (form && form.ariaBusy !== 'true') update(form, detail.reactions[id] || {});
            }
        });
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
                update(form, await response.json());
            } catch {
                failed();
            } finally {
                form.ariaBusy = 'false';
            }
        });
    })();
</script>
