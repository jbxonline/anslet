export function onlineMembers(channel, presence) {
    const members = new Map();
    function render() {
        presence.hidden = !members.size;
        presence.querySelector('summary').textContent = members.size + ' online';
        presence.querySelector('ul').replaceChildren(...Array.from(members.values()).sort().map(name => {
            const item = presence.ownerDocument.createElement('li');
            item.textContent = name;
            return item;
        }));
    }

    channel.here(users => {
        members.clear();
        for (const user of users) members.set(user.id, user.name);
        render();
    }).joining(user => {
        members.set(user.id, user.name);
        render();
    }).leaving(user => {
        members.delete(user.id);
        render();
    });
    return () => {
        members.clear();
        presence.open = false;
        render();
    };
}

export function typingIndicator(channel, indicator, thread, connected) {
    const me = JSON.parse(indicator.dataset.member);
    const peer = indicator.dataset.peer;
    const sender = peer ? { id: me.id } : me;
    const writers = new Map();
    const document = indicator.ownerDocument;
    const form = document.getElementById('reply');
    let lastSent = 0, idle;

    function render() {
        const names = Array.from(writers.values(), writer => writer.name);
        indicator.hidden = !names.length;
        const label = names.length > 2 ? names.length + ' people are typing'
            : names.length === 2 ? names.join(' and ') + ' are typing'
            : names.length === 1 ? names[0] + ' is typing' : '';
        if (indicator.firstElementChild.textContent !== label) indicator.firstElementChild.textContent = label;
    }

    channel.listenForWhisper('typing', data => {
        // Client events are untrusted. They never supply HTML or message content.
        if (!connected() || data?.thread !== thread || data.id === me.id || typeof data.id !== 'string' || data.id.length > 64) return;
        const name = peer || data.name;
        if (typeof name !== 'string' || !name.trim()) return;
        const id = peer ? 'peer' : data.id;
        clearTimeout(writers.get(id)?.timeout);
        if (data.active === true) {
            const timeout = setTimeout(() => {
                writers.delete(id);
                render();
            }, 3000);
            writers.set(id, { name: name.slice(0, 80), timeout });
        } else {
            writers.delete(id);
        }
        render();
    });

    function finish() {
        clearTimeout(idle);
        if (lastSent && connected()) channel.whisper('typing', { ...sender, thread, active: false });
        lastSent = 0;
    }

    form?.addEventListener('input', event => {
        if (!connected() || form.querySelector('button[type=submit]').disabled) return;
        const field = event.target;
        if (field.id !== 'message' && !field.isContentEditable) return;
        if (!(field.value ?? field.textContent).trim()) return finish();
        clearTimeout(idle);
        idle = setTimeout(() => { lastSent = 0; }, 3000);
        if (lastSent && Date.now() - lastSent < 1500) return;
        channel.whisper('typing', { ...sender, thread, active: true });
        lastSent = Date.now();
    });
    form?.addEventListener('submit', finish);
    form?.addEventListener('focusout', finish);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) finish();
    });

    return () => {
        clearTimeout(idle);
        lastSent = 0;
        for (const writer of writers.values()) clearTimeout(writer.timeout);
        writers.clear();
        render();
    };
}
