<script>
    (() => {
        let conversation = document.getElementById('conversation');
        let log = document.getElementById('messages');
        const jump = document.getElementById('new-messages');
        // Keep the opening post in view when a short forum thread nearly fits.
        const linkedMessage = /^#(message|update)-/.test(location.hash);
        if (!linkedMessage && log.children.length > 1 && log.scrollHeight - log.clientHeight >= log.firstElementChild.offsetHeight) {
            log.scrollTop = log.scrollHeight;
        }

        /** @type {HTMLFormElement} */
        const form = document.getElementById('reply');
        if ((!form && !conversation.dataset.poll) || !window.fetch) return;

        const status = document.getElementById('send-status');
        /** @type {HTMLTextAreaElement} */
        const input = document.getElementById('message');
        const send = form?.querySelector('button[type="submit"]');
        const read = () => input.ansletEditor?.read() ?? input.value;
        const focus = () => input.ansletEditor ? input.ansletEditor.focus() : input.focus();
        const context = form?.elements.namedItem('context')?.value || conversation.dataset.context;
        const headers = { Accept: 'application/json' };
        const reconnecting = 'Checking for new messages again shortly…';
        let timer, pending, stopped = false, postingRevoked = false;
        let live = false, queued = false, retry = false;
        const activeChannel = conversation.closest('[data-live-channel], [data-direct-layout]');
        const changed = new Set();
        let recount = false;

        const atBottom = () => log.scrollHeight - log.scrollTop - log.clientHeight < 48;
        if (jump) {
            let following = !linkedMessage;
            jump.addEventListener('click', () => {
                log.scrollTop = log.scrollHeight;
                if (form) focus();
                else log.focus();
            });
            log.addEventListener('scroll', () => {
                following = atBottom();
                if (following) jump.hidden = true;
            });
            if (form && matchMedia('(pointer: fine)').matches && form.requestSubmit) {
                document.getElementById('send-hint').hidden = false;
                input.closest('.anslet-editor').addEventListener('keydown', event => {
                    if (event.target !== input && !(event.target instanceof HTMLElement && event.target.isContentEditable)) return;
                    if (event.defaultPrevented || event.key !== 'Enter' || event.shiftKey || event.isComposing) return;
                    event.preventDefault();
                    event.stopPropagation();
                    if (!event.repeat && read().trim()) form.requestSubmit();
                }, true);
            }
            // Keep the latest message visible when the composer grows or the viewport changes.
            if (following) log.scrollTop = log.scrollHeight;
            if (window.ResizeObserver) new ResizeObserver(() => {
                if (following) log.scrollTop = log.scrollHeight;
            }).observe(log);
        }

        function stop(text) {
            stopped = true;
            clearTimeout(timer);
            conversation.dispatchEvent(new Event('anslet:stop'));
            if (send) send.disabled = true;
            status.textContent = text;
        }

        function unavailable(code) {
            conversation.replaceChildren();
            document.getElementById('timeline')?.replaceChildren();
            document.querySelector('.feed-thread .feed-entry')?.replaceChildren();
            stop(code === 409
                ? 'The conversation or its audience changed. Reload before sending.'
                : 'This conversation is no longer available. Reload to check your access.');
        }

        function retryLater() {
            retry = true;
            if (!status.textContent) status.textContent = reconnecting;
        }

        async function refresh() {
            const url = new URL(conversation.dataset.poll || form.action);
            url.searchParams.set('after', log.lastElementChild?.dataset.message || '0');
            if (context) url.searchParams.set('context', context);
            if (activeChannel && (recount || !live || retry)) {
                const posts = activeChannel.querySelectorAll('.channel-post');
                for (const post of Array.from(posts).slice(-50)) changed.add(post.dataset.message);
                recount = false;
            }
            const entries = Array.from(changed).slice(0, 50);
            if (entries.length) url.searchParams.set('entries', entries.join(','));
            for (const id of entries) changed.delete(id);
            retry = false;
            try {
                const response = await fetch(url, { headers, cache: 'no-store' });
                if ([401, 403, 404, 409].includes(response.status)) return unavailable(response.status);
                if (!response.ok) return retryLater();
                const { html, open, revision, more, canPost, activity } = await response.json();
                if (stopped) return;
                const follow = atBottom();
                if (activity?.replies) {
                    activeChannel?.querySelector('.timeline').dispatchEvent(new CustomEvent('anslet:activity', { detail: activity }));
                }
                if (revision !== undefined && revision !== Number(conversation.dataset.revision)) {
                    // A moderator or topic starter changed an earlier post. Keep the reply draft in place.
                    const previous = log.scrollTop;
                    const page = await fetch(conversation.dataset.url, { cache: 'no-store' });
                    const fresh = new DOMParser().parseFromString(await page.text(), 'text/html').getElementById('conversation');
                    if (!page.ok || !fresh) {
                        conversation.replaceChildren();
                        return stop('Reload to check your access to this conversation.');
                    }
                    conversation.replaceWith(fresh);
                    conversation = fresh;
                    log = conversation.querySelector('#messages');
                    log.scrollTop = previous;
                } else if (html) {
                    log.querySelector('.empty')?.remove();
                    log.insertAdjacentHTML('beforeend', html);
                    if (conversation.dataset.direct) document.dispatchEvent(new CustomEvent('anslet:direct', { detail: conversation.dataset.direct }));
                    if (jump && !follow) jump.hidden = false;
                }
                if (follow) log.scrollTop = log.scrollHeight;
                if (form && canPost === false) {
                    postingRevoked = true;
                    send.disabled = true;
                    status.textContent = conversation.dataset.direct
                        ? 'Replies are closed. Reload to see the latest settings.'
                        : 'Your posting access changed. Reload to see the latest channel settings.';
                }
                if (open === false) stop('Replies are closed. Reload to see the latest topic settings.');
                if (status.textContent === reconnecting) status.textContent = '';
                if (activeChannel && !more) conversation.dispatchEvent(new Event('anslet:refreshed'));
                return more;
            } catch {
                retryLater();
            }
        }

        async function poll() {
            clearTimeout(timer);
            if (stopped || document.hidden) return;
            // A change can arrive while the previous response is already in flight.
            if (pending) {
                queued = true;
                return pending;
            }
            queued = false;
            pending = refresh();
            const more = await pending;
            pending = null;
            if (stopped || document.hidden) return;
            if (!retry && (more || queued || changed.size)) timer = setTimeout(poll, 0);
            else if (!live || retry) timer = setTimeout(poll, 5000);
        }
        timer = setTimeout(poll, 5000);
        document.addEventListener('visibilitychange', () => {
            recount = true;
            poll();
        });
        if (activeChannel) {
            conversation.addEventListener('anslet:subscription', ({ detail }) => {
                live = detail;
                recount = true;
                poll();
            });
            conversation.addEventListener('anslet:changed', ({ detail }) => {
                if (detail.entry) changed.add(String(detail.entry));
                poll();
            });
        }

        form?.addEventListener('submit', async event => {
            event.preventDefault();
            if (send.disabled) return;
            send.disabled = true;
            status.textContent = '';
            const draft = input.value;
            const failed = () => {
                status.textContent = 'Could not confirm delivery. Check the conversation before sending again.';
            };
            try {
                const response = await fetch(form.action, { method: 'POST', headers, body: new FormData(form) });
                if (response.status === 422) {
                    const { errors, message } = await response.json();
                    if (errors?.message && read() === draft) {
                        window.AnsletForms.setError(input, errors.message[0]);
                        window.AnsletForms.focusFirst(input);
                    } else {
                        status.textContent = message;
                    }
                    return;
                }
                if (stopped) return;
                if (context && [401, 403, 404, 409, 419].includes(response.status)) return unavailable(response.status);
                if ([401, 403, 404, 419].includes(response.status)) return stop('Unable to reply. Reload to check your access and topic settings.');
                if (response.status !== 204) return failed();
                if (read() === draft) {
                    if (input.ansletEditor) input.ansletEditor.clear();
                    else input.value = '';
                }
                await pending;
                await poll();
                log.scrollTop = log.scrollHeight;
                focus();
            } catch {
                failed();
            } finally {
                send.disabled = stopped || postingRevoked;
            }
        });
    })();
</script>
