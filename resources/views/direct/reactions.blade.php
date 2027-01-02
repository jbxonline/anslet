@use('Anslet\Support\DirectReactions')
<dialog id="emoji-picker" aria-labelledby="emoji-title" data-url="{{ route('anslet.direct.emoji', ['v' => filemtime(DirectReactions::PALETTE)]) }}">
    <header>
        <h2 id="emoji-title">Add a reaction</h2>
        <button type="button" aria-label="Close emoji picker">×</button>
    </header>
    <div class="emoji-filters">
        <input type="search" autocomplete="off" placeholder="Search emoji" aria-label="Search emoji" autofocus>
        <select aria-label="Skin tone">
            <option value="0">Default tone</option>
            <option value="1">🏻 Light</option>
            <option value="2">🏼 Medium light</option>
            <option value="3">🏽 Medium</option>
            <option value="4">🏾 Medium dark</option>
            <option value="5">🏿 Dark</option>
            <option value="all">All variations</option>
        </select>
    </div>
    <div class="emoji-groups" role="group" aria-label="Emoji categories">
        @foreach (['Smileys and emotion' => '😀', 'People and body' => '👋', 'Components' => '🦱', 'Animals and nature' => '🐻',
                   'Food and drink' => '🍎', 'Travel and places' => '🚀', 'Activities' => '⚽', 'Objects' => '💡', 'Symbols' => '🔣', 'Flags' => '🏁'] as $label => $symbol)
            <button type="button" value="{{ $loop->index }}" title="{{ $label }}" aria-label="{{ $label }}">{{ $symbol }}</button>
        @endforeach
    </div>
    <div class="emoji-results" role="group" aria-label="Emoji"></div>
    <p class="hint" role="status"></p>
</dialog>
<script>
    (() => {
        const layout = document.querySelector('[data-direct-layout]');
        const picker = document.getElementById('emoji-picker');
        if (!(picker instanceof HTMLDialogElement)) return;
        const search = picker.querySelector('input');
        const tone = picker.querySelector('select');
        const groups = picker.querySelector('.emoji-groups');
        const results = picker.querySelector('.emoji-results');
        const status = picker.querySelector('[role=status]');
        let target, palette, group = 0;

        function render() {
            if (!palette) return;
            const query = search.value.trim().toLowerCase();
            for (const button of groups.children) {
                button.setAttribute('aria-pressed', !query && Number(button.value) === group);
            }
            const items = document.createDocumentFragment();
            for (const [emoji, [label, category, keywords, skin]] of palette) {
                if (query ? ![emoji, label, keywords].join(' ').toLowerCase().includes(query) : category !== group) continue;
                if (skin !== null && tone.value !== 'all' && Number(tone.value) !== skin && query !== emoji) continue;
                const button = document.createElement('button');
                button.type = 'button';
                button.value = button.textContent = emoji;
                button.title = label;
                button.setAttribute('aria-label', label);
                items.append(button);
            }
            results.replaceChildren(items);
            results.scrollTop = 0;
            status.textContent = results.children.length ? (query ? 'Search results' : groups.children[group].getAttribute('title')) : 'No matching emoji';
        }

        function update(form, counts) {
            const buttons = Object.entries(counts).map(([emoji, reaction]) => {
                const button = document.createElement('button');
                button.type = 'submit';
                button.name = 'reaction';
                button.value = emoji;
                button.textContent = emoji + ' ' + reaction.total;
                button.setAttribute('aria-pressed', reaction.mine);
                button.disabled = form.querySelector('.direct-react').hidden;
                return button;
            });
            form.querySelector('.direct-chips').replaceChildren(...buttons);
        }

        /** @returns {Promise<object>} */
        async function fetchJson(url, options = {}) {
            const response = await fetch(url, options);
            if (!response.ok) throw new Error(response.statusText);
            const data = await response.json();
            if (!data || typeof data !== 'object') throw new Error('Expected a JSON object');
            return data;
        }

        async function react(form, emoji) {
            if (!form?.isConnected || form.ariaBusy === 'true' || form.querySelector('.direct-react').hidden) return;
            form.ariaBusy = 'true';
            const data = new FormData(form);
            data.set('reaction', emoji);
            const error = form.querySelector('.error');
            error.textContent = '';
            try {
                update(form, await fetchJson(form.action, { method: 'POST', headers: { Accept: 'application/json' }, body: data }));
            } catch {
                error.textContent = 'Could not confirm this reaction. Reload to check.';
            } finally {
                form.ariaBusy = 'false';
            }
        }

        layout.addEventListener('submit', event => {
            if (!(event.target instanceof HTMLFormElement) || !event.target.matches('.reactions') || !event.submitter) return;
            event.preventDefault();
            react(event.target, event.submitter.value);
        });
        layout.addEventListener('click', async event => {
            const button = event.target.closest('.direct-react');
            if (!button) return;
            target = button.form;
            search.value = '';
            picker.showModal();
            if (!palette) {
                status.textContent = 'Loading emoji…';
                try {
                    palette = Object.entries(await fetchJson(picker.dataset.url));
                } catch {
                    status.textContent = 'Could not load emoji. Reopen to retry.';
                    return;
                }
            }
            render();
        });
        picker.querySelector('header button').addEventListener('click', () => picker.close());
        picker.addEventListener('click', event => {
            if (event.target === picker) picker.close();
        });
        search.addEventListener('input', render);
        tone.addEventListener('change', render);
        groups.addEventListener('click', event => {
            if (!(event.target instanceof HTMLButtonElement)) return;
            group = Number(event.target.value);
            search.value = '';
            render();
        });
        results.addEventListener('click', event => {
            if (!(event.target instanceof HTMLButtonElement)) return;
            picker.close();
            react(target, event.target.value);
        });
        results.addEventListener('pointerover', event => {
            if (event.target instanceof HTMLButtonElement) status.textContent = event.target.title;
        });

        layout.querySelector('.timeline').addEventListener('anslet:activity', ({ detail }) => {
            const shortcut = layout.querySelector('.unread-thread');
            if (shortcut) {
                const url = new URL(shortcut.href);
                url.searchParams.set('thread', detail.unreadThread);
                shortcut.hidden = !detail.unreadThread;
                shortcut.href = url;
            }
            for (const [id, count] of Object.entries(detail.replies)) {
                const message = document.getElementById('message-' + id);
                if (!message) continue;
                const form = message.querySelector('.reactions');
                form.querySelector('.direct-react').hidden = !detail.canReact;
                if (form.ariaBusy !== 'true') update(form, detail.reactions[id] || {});
                const replies = message.querySelector('.reply-count');
                if (!replies) continue;
                replies.parentElement.hidden = !detail.canReply && !Number(count);
                replies.textContent = !Number(count) ? 'Reply in thread' : Number(count) === 1 ? '1 reply' : count + ' replies';
                const unread = message.querySelector('.direct-unread');
                unread.hidden = !Number(detail.unread[id]);
                unread.textContent = detail.unread[id] + ' unread';
            }
        });
    })();
</script>
