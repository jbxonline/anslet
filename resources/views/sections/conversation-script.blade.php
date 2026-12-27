<script>
    (() => {
        let conversation = document.getElementById('conversation');
        let log = document.getElementById('messages');
        const jump = document.getElementById('new-messages');
        // Keep the opening post in view when a short forum thread nearly fits.
        const linkedMessage = location.hash.startsWith('#message-');
        if (!linkedMessage && log.children.length > 1 && log.scrollHeight - log.clientHeight >= log.firstElementChild.offsetHeight) {
            log.scrollTop = log.scrollHeight;
        }

        /** @type {HTMLFormElement} */
        const form = document.getElementById('reply');
        if (!form || !window.fetch) return;

        const status = document.getElementById('send-status');
        /** @type {HTMLTextAreaElement} */
        const input = document.getElementById('message');
        const send = form.querySelector('button[type="submit"]');
        const read = () => input.ansletEditor?.read() ?? input.value;
        const focus = () => input.ansletEditor ? input.ansletEditor.focus() : input.focus();
        const context = form.elements.namedItem('context');
        const headers = { Accept: 'application/json' };
        const reconnecting = 'Checking for new messages again shortly…';
        let timer, pending, stopped = false;

        const atBottom = () => log.scrollHeight - log.scrollTop - log.clientHeight < 48;
        if (jump) {
            let following = !linkedMessage;
            jump.addEventListener('click', () => {
                log.scrollTop = log.scrollHeight;
                focus();
            });
            log.addEventListener('scroll', () => {
                following = atBottom();
                if (following) jump.hidden = true;
            });
            if (matchMedia('(pointer: fine)').matches && form.requestSubmit) {
                document.getElementById('send-hint').hidden = false;
                input.closest('.anslet-editor').addEventListener('keydown', event => {
                    if (event.target !== input && !event.target.isContentEditable) return;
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
            send.disabled = true;
            status.textContent = text;
        }

        function unavailable(code) {
            conversation.replaceChildren();
            stop(code === 409
                ? 'The conversation or its audience changed. Reload before sending.'
                : 'This conversation is no longer available. Reload to check your access.');
        }

        function retryLater() {
            if (!status.textContent) status.textContent = reconnecting;
        }

        async function refresh() {
            const url = new URL(form.action);
            url.searchParams.set('after', log.lastElementChild?.dataset.message || '0');
            if (context) url.searchParams.set('context', context.value);
            try {
                const response = await fetch(url, { headers, cache: 'no-store' });
                if ([401, 403, 404, 409].includes(response.status)) return unavailable(response.status);
                if (!response.ok) return retryLater();
                const { html, open, revision, more } = await response.json();
                if (stopped) return;
                const follow = atBottom();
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
                    if (jump && !follow) jump.hidden = false;
                }
                if (follow) log.scrollTop = log.scrollHeight;
                if (open === false) stop('Replies are closed. Reload to see the latest topic settings.');
                if (status.textContent === reconnecting) status.textContent = '';
                return more;
            } catch {
                retryLater();
            }
        }

        async function poll() {
            clearTimeout(timer);
            if (stopped || document.hidden || pending) return;
            pending = refresh();
            const more = await pending;
            pending = null;
            if (!stopped) timer = setTimeout(poll, more ? 0 : 5000);
        }
        timer = setTimeout(poll, 5000);
        document.addEventListener('visibilitychange', poll);

        form.addEventListener('submit', async event => {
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
                send.disabled = stopped;
            }
        });
    })();
</script>
