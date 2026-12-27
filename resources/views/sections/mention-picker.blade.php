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
        let timer, pending, active, start;

        function close() {
            clearTimeout(timer);
            pending?.abort();
            list.hidden = true;
            input.removeAttribute('aria-activedescendant');
        }

        function position() {
            if (list.hidden) return;
            const box = (input.closest('.composer') || input).getBoundingClientRect();
            const viewport = window.visualViewport;
            const top = viewport?.offsetTop || 0;
            const bottom = top + (viewport?.height || innerHeight);
            const above = box.top - top - 76;
            const below = bottom - box.bottom - 14;
            list.style.left = Math.min(box.left, innerWidth - list.offsetWidth - 12) + 'px';
            list.style.maxHeight = Math.max(64, Math.min(260, Math.max(above, below))) + 'px';
            list.style.top = (above > below ? box.top - list.offsetHeight - 6 : box.bottom + 6) + 'px';
        }

        function select(index) {
            const options = list.children;
            options[active]?.setAttribute('aria-selected', 'false');
            active = (index + options.length) % options.length;
            const option = options[active];
            option.setAttribute('aria-selected', 'true');
            input.setAttribute('aria-activedescendant', option.id);
            option.scrollIntoView({ block: 'nearest' });
        }

        function choose(option) {
            const end = input.selectionStart;
            const space = !/^[\s.,!?;:)]/.test(input.value.slice(end));
            const text = '@' + option.dataset.handle + (space ? ' ' : '');
            close();
            if (input.value.length + text.length - (end - start) > input.maxLength) return;
            input.setRangeText(text, start, end, 'end');
            input.focus();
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
                    option.id = 'mention-' + list.children.length;
                    option.dataset.handle = user.handle;
                    const name = document.createElement('strong');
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
            const end = input.selectionStart;
            if (end !== input.selectionEnd || input.matches(':disabled')) return;
            const match = input.value.slice(0, end).match(/(?<![\p{L}\p{N}_@/\\])@([\p{L}\p{N}_.-]{0,100})$/u);
            if (!match) return;
            start = match.index;
            timer = setTimeout(() => search(match[1]), match[1] ? 120 : 0);
        }

        input.addEventListener('input', update);
        input.addEventListener('click', update);
        input.addEventListener('blur', close);
        input.form.addEventListener('submit', close);
        input.addEventListener('keydown', event => {
            if (event.isComposing) return;
            if (['Escape', 'ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return close();
            if (list.hidden || !list.children.length) return;
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                select(active + (event.key === 'ArrowDown' ? 1 : -1));
            } else if ((event.key === 'Enter' || event.key === 'Tab') && !event.shiftKey) {
                choose(list.children[active]);
            } else return;
            event.preventDefault();
        });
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
