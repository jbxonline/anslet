import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { onlineMembers, typingIndicator } from './live-status.mjs';

// The normal conversation script starts polling independently of this optional bundle.
const config = document.currentScript.dataset;
if (window.fetch && window.WebSocket) {
    const connection = JSON.parse(config.connection);
    const echo = new Echo(Object.assign(connection, {
        Pusher,
        enabledTransports: ['ws', 'wss'],
        withoutInterceptors: true,
        authEndpoint: config.auth,
        csrfToken: config.csrf,
        auth: { headers: { Accept: 'application/json' } },
    }));

    const layout = document.querySelector('[data-live-channel]');
    const unread = channelMenu(echo, layout?.getAttribute('data-live-channel'));
    if (layout) conversation(echo, layout, unread);

    window.addEventListener('pagehide', () => echo.disconnect());
    window.addEventListener('pageshow', event => {
        if (event.persisted) echo.connector.pusher.connect();
    });
}

// Pusher resubscribes on reconnect. Retry transient authorization errors on a healthy socket too.
function subscribe(channel) {
    let retry;
    channel.error(({ status }) => {
        if ([401, 403, 404, 419].includes(status)) return;
        clearTimeout(retry);
        retry = setTimeout(() => {
            if (channel.pusher.channel(channel.name) === channel.subscription) channel.subscribe();
        }, 10000);
    });
    channel.subscribed(() => clearTimeout(retry));
    return channel;
}

function channelMenu(echo, active) {
    const links = document.querySelectorAll('.channel-links [data-channel]');
    if (!links.length) return () => {};
    let timer, pending;

    function badge(parent, count, label) {
        let span = parent.querySelector('.count');
        if (!count) return span?.remove();
        if (!span) {
            span = document.createElement('span');
            span.className = 'count forum-alert';
            parent.append(span);
        }
        span.setAttribute('aria-label', count + ' ' + label);
        span.textContent = count;
    }

    function refresh() {
        clearTimeout(timer);
        if (document.hidden) return;
        timer = setTimeout(async () => {
            pending?.abort();
            pending = new AbortController();
            try {
                const response = await fetch(config.unread, {
                    headers: { Accept: 'application/json' }, cache: 'no-store', signal: pending.signal,
                });
                if (!response.ok) return;
                const counts = await response.json();
                let total = 0;
                for (const link of links) {
                    const count = Number(counts[link.dataset.channel]) || 0;
                    badge(link, count, count === 1 ? 'unread message' : 'unread messages');
                    total += count;
                }
                badge(document.querySelector('#channel-list summary'), total, 'unread across channels');
            } catch {
                // Keep the last known counts until the next signal.
            }
        }, 100);
    }

    for (const link of links) {
        // Reading the sidebar must not announce presence or receive typing activity.
        if (link.dataset.channel === active) continue;
        subscribe(echo.private('anslet.unread.' + link.dataset.channel))
            .subscribed(refresh).listen('.anslet.changed', refresh);
    }
    document.addEventListener('visibilitychange', refresh);
    return refresh;
}

function conversation(echo, layout, unread) {
    const log = layout.querySelector('#conversation');
    const name = 'anslet.channel.' + layout.dataset.liveChannel;
    const channel = subscribe(echo.private(name));
    const status = layout.querySelector('.live-status');
    const typing = layout.querySelector('.typing');
    const presence = layout.querySelector('.presence');
    let connected = false;
    const clearTyping = typing && typingIndicator(channel, typing, layout.dataset.thread, () => connected);
    const clearPresence = presence && onlineMembers(subscribe(echo.join(name)), presence);

    function setConnected(value) {
        if (status) status.hidden = !value;
        if (!value) {
            clearTyping?.();
            clearPresence?.();
        }
        connected = value;
        log.dispatchEvent(new CustomEvent('anslet:subscription', { detail: value }));
    }

    channel.subscribed(() => setConnected(true))
        .error(() => setConnected(false))
        .listen('.anslet.changed', detail => log.dispatchEvent(new CustomEvent('anslet:changed', { detail })));
    const unbind = echo.connector.onConnectionChange(state => {
        if (state !== 'connected' && connected) setConnected(false);
    });

    log.addEventListener('anslet:refreshed', unread);
    log.addEventListener('anslet:stop', () => {
        unbind();
        setConnected(false);
        echo.leave(name);
    }, { once: true });
}
