<div id="mention-options" role="listbox" aria-label="Mention someone" hidden data-url="{{ route('anslet.mentions', $section) }}"></div>
<script>
    (() => {
        /** @type {HTMLTextAreaElement} */
        const input = document.getElementById('message');
        /** @type {HTMLDivElement} */
        const list = document.getElementById('mention-options');
        if (!window.fetch) return;
        // Keep the list outside the scrolling conversation, including on narrow screens.
        document.body.append(list);
        input.setAttribute('aria-controls', list.id);
        input.setAttribute('aria-autocomplete', 'list');
        const editor = input.closest('.anslet-editor');
        const textbox = () => input.hidden ? editor.querySelector('[contenteditable=true]') : input;
        let timer, pending, active, token;

        function cursor() {
            if (input.hidden) return input.ansletEditor.cursor();
            const end = input.selectionStart;
            if (end !== input.selectionEnd || input.disabled) return;
            return {
                before: input.value.slice(0, end),
                after: input.value.slice(end),
                replace(length, text) {
                    input.setRangeText(text, end - length, end, 'end');
                    input.focus();
                },
            };
        }

        function close() {
            clearTimeout(timer);
            pending?.abort();
            list.hidden = true;
            textbox().removeAttribute('aria-activedescendant');
        }

        function position() {
            if (list.hidden) return;
            const box = (input.closest('.composer') || textbox()).getBoundingClientRect();
            const viewport = window.visualViewport;
            const top = viewport?.offsetTop || 0;
            const bottom = top + (viewport?.height || innerHeight);
            const above = box.top - top - 76;
            const below = bottom - box.bottom - 14;
            list.style.left = Math.min(box.left, innerWidth - list.offsetWidth - 12) + 'px';
            list.style.setProperty('--available-height', Math.max(64, Math.min(260, Math.max(above, below))) + 'px');
            list.style.top = (above > below ? box.top - list.offsetHeight - 6 : box.bottom + 6) + 'px';
        }

        function select(index) {
            const options = list.children;
            options[active]?.setAttribute('aria-selected', 'false');
            active = (index + options.length) % options.length;
            const option = options[active];
            option.setAttribute('aria-selected', 'true');
            textbox().setAttribute('aria-activedescendant', option.id);
            option.scrollIntoView({ block: 'nearest' });
        }

        function choose(option) {
            const range = cursor();
            close();
            if (!range?.before.endsWith(token)) return;
            const space = !/^[\s.,!?;:)]/.test(range.after);
            const text = '@' + option.dataset.handle + (space ? ' ' : '');
            const draft = input.ansletEditor?.read() ?? input.value;
            if (draft.length + text.length - token.length > input.maxLength) return;
            range.replace(token.length, text);
        }

        async function search(query) {
            const url = new URL(list.dataset.url);
            url.searchParams.set('query', query);
            pending = new AbortController();
            const { signal } = pending;
            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' }, cache: 'no-store', signal
                });
                if (!response.ok) return;
                const users = await response.json();
                if (signal.aborted) return;
                list.replaceChildren();
                if (!users.length) {
                    list.textContent = query ? 'No matching users' : 'No other users to mention here';
                }
                for (const user of users) {
                    /** @type {HTMLDivElement} */
                    const option = document.createElement('div');
                    option.setAttribute('role', 'option');
                    option.setAttribute('aria-selected', 'false');
                    option.id = 'mention-' + list.children.length;
                    option.dataset.handle = user.handle;
                    const name = document.createElement('span');
                    name.textContent = user.name;
                    option.append(name);
                    if (user.name !== '@' + user.handle) option.append('@' + user.handle);
                    list.append(option);
                }
                list.hidden = false;
                position();
                if (users.length) select(0);
            } catch {
                // A failed lookup must never block sending the draft.
            }
        }

        function update() {
            close();
            const match = cursor()?.before.match(/(?<![\p{L}\p{N}_@/\\])@([\p{L}\p{N}_.-]{0,100})$/u);
            if (!match) return;
            token = match[0];
            timer = setTimeout(() => search(match[1]), match[1] ? 120 : 0);
        }

        for (const type of ['click', 'input']) {
            editor.addEventListener(type, event => {
                if (event.target === textbox()) queueMicrotask(update);
            });
        }
        editor.addEventListener('focusout', close);
        input.form.addEventListener('submit', close);
        // Handle choices before the visual editor or chat consumes Enter and Tab.
        editor.addEventListener('keydown', event => {
            if (event.target !== textbox() || event.isComposing) return;
            if (['Escape', 'ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return close();
            if (list.hidden || !list.children.length) return;
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                select(active + (event.key === 'ArrowDown' ? 1 : -1));
            } else if ((event.key === 'Enter' || event.key === 'Tab') && !event.shiftKey) {
                choose(list.children[active]);
            } else return;
            event.preventDefault();
            event.stopPropagation();
        }, true);
        list.addEventListener('mousedown', event => event.preventDefault());
        list.addEventListener('click', event => {
            const option = event.target.closest('[role=option]');
            if (option) choose(option);
        });
        window.addEventListener('resize', position);
        window.addEventListener('scroll', position);
        window.visualViewport?.addEventListener('resize', position);
    })();
</script>
