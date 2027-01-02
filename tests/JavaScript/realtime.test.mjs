import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { setImmediate } from 'node:timers/promises';
import { runInNewContext } from 'node:vm';
import { onlineMembers, typingIndicator } from '../../resources/js/live-status.mjs';

// Exercise the same inline scheduler as the no-bundle fallback, with a read-only timeline.
function timeline(t) {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const conversation = new EventTarget();
    conversation.dataset = { poll: 'https://example.test/messages', context: 'reader' };
    conversation.closest = () => ({ querySelectorAll: () => [] });
    const log = {
        children: [], querySelector: () => null,
        insertAdjacentHTML(_, id) {
            this.children.push(id);
            this.lastElementChild = { dataset: { message: id } };
        },
    };
    conversation.replaceChildren = () => { log.children = []; };
    const document = new EventTarget();
    document.querySelector = () => null;
    document.getElementById = id => ({ conversation, messages: log, 'send-status': {} })[id];
    const requests = [];
    function fetch(url) {
        assert.equal(url.searchParams.get('context'), 'reader');
        return new Promise(resolve => requests.push({
            after: url.searchParams.get('after'),
            respond: (html, more = false, status = 200) => resolve({ ok: status === 200, status, json: () => ({ html, more }) }),
        }));
    }
    const source = readFileSync(new URL('../../resources/views/sections/conversation-script.blade.php', import.meta.url), 'utf8');
    runInNewContext(source.slice(source.indexOf('<script>') + 8, source.indexOf('</script>')), {
        window: { fetch }, location: { hash: '' }, document, URL, fetch, Event, CustomEvent, setTimeout, clearTimeout,
    });
    return {
        log, requests, document,
        subscription: detail => conversation.dispatchEvent(new CustomEvent('anslet:subscription', { detail })),
        change: () => conversation.dispatchEvent(new CustomEvent('anslet:changed', { detail: {} })),
        async tick(ms) {
            await setImmediate();
            t.mock.timers.tick(ms);
        },
    };
}

test('polls until subscribed, resumes on disconnect and drains missed pages on reconnect', async t => {
    const { requests, tick, subscription, log } = timeline(t);
    await tick(4999);
    assert.equal(requests.length, 0);
    await tick(1);
    requests[0].respond('1');
    await tick(0);
    subscription(true);
    requests[1].respond('2');
    await tick(10000);
    assert.equal(requests.length, 2);
    subscription(false);
    requests[2].respond('');
    await tick(5000);
    requests[3].respond('3');
    await tick(0);
    subscription(true);
    requests[4].respond('4', true);
    await tick(0);
    requests[5].respond('5');
    await tick(10000);
    assert.deepEqual(requests.map(r => r.after), ['0', '1', '2', '2', '3', '4']);
    assert.deepEqual(log.children, ['1', '2', '3', '4', '5']);
});

test('coalesces signals during a fetch, retries a failed fetch and stops on revoked access', async t => {
    const { requests, tick, subscription, change, log } = timeline(t);
    subscription(true);
    change();
    change();
    assert.equal(requests.length, 1);
    requests[0].respond('10');
    await tick(0);
    assert.equal(requests[1].after, '10');
    requests[1].respond('', false, 503);
    await tick(5000);
    assert.equal(requests[2].after, '10');
    requests[2].respond('', false, 403);
    await tick(10000);
    change();
    assert.deepEqual(log.children, []);
    assert.equal(requests.length, 3);
});

test('defers hidden-tab changes until visible', async t => {
    const { requests, subscription, change, document } = timeline(t);
    document.hidden = true;
    subscription(true);
    change();
    assert.equal(requests.length, 0);
    document.hidden = false;
    document.dispatchEvent(new Event('visibilitychange'));
    assert.equal(requests.length, 1);
});

test('throttles typing without sharing drafts and clears the indicator on send, expiry and disconnect', t => {
    t.mock.timers.enable({ apis: ['Date', 'setTimeout'], now: 10000 });
    const whispers = [];
    const channel = {
        listenForWhisper(event, callback) { this.receive = callback; },
        whisper(event, data) { whispers.push(data); },
    };
    const form = Object.assign(new EventTarget(), { id: 'message', value: 'private draft', querySelector: () => ({ disabled: false }) });
    const document = Object.assign(new EventTarget(), { getElementById: () => form });
    const me = { id: 'a', name: 'Alex' };
    const indicator = { ownerDocument: document, firstElementChild: {}, hidden: true, dataset: { member: JSON.stringify(me) } };
    const clear = typingIndicator(channel, indicator, '7', () => true);
    form.dispatchEvent(new Event('input'));
    form.dispatchEvent(new Event('input'));
    assert.deepEqual(whispers, [{ ...me, thread: '7', active: true }]);
    t.mock.timers.tick(1500);
    form.dispatchEvent(new Event('input'));
    form.dispatchEvent(new Event('submit'));
    assert.deepEqual(whispers.map(w => w.active), [true, true, false]);
    channel.receive(whispers[0]);
    channel.receive({ id: 'b', name: 'Sam', thread: '8', active: true });
    assert.equal(indicator.hidden, true);
    channel.receive({ id: 'b', name: 'Sam', thread: '7', active: true });
    channel.receive({ id: 'c', name: 'Lee', thread: '7', active: true });
    assert.equal(indicator.firstElementChild.textContent, 'Sam and Lee are typing');
    channel.receive({ id: 'b', name: 'Sam', thread: '7', active: false });
    assert.equal(indicator.firstElementChild.textContent, 'Lee is typing');
    t.mock.timers.tick(3000);
    assert.equal(indicator.hidden, true);
    channel.receive({ id: 'c', name: 'Lee', thread: '7', active: true });
    clear();
    assert.equal(indicator.hidden, true);
});

test('DM typing shares no name or draft and shows only the local contact label in the matching thread', t => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const channel = {
        listenForWhisper(event, callback) { this.receive = callback; },
        whisper(event, data) { this.sent = data; },
    };
    const form = Object.assign(new EventTarget(), { id: 'message', value: 'private draft', querySelector: () => ({ disabled: false }) });
    const document = Object.assign(new EventTarget(), { getElementById: () => form });
    const indicator = {
        ownerDocument: document, firstElementChild: {}, hidden: true,
        dataset: { member: JSON.stringify({ id: 'a', name: 'Alex' }), peer: 'Sam' },
    };
    typingIndicator(channel, indicator, '7', () => true);
    form.dispatchEvent(new Event('input'));
    assert.deepEqual(channel.sent, { id: 'a', thread: '7', active: true });
    channel.receive(channel.sent);
    channel.receive({ id: 'b', thread: '', active: true });
    assert.equal(indicator.hidden, true);
    channel.receive({ id: 'b', thread: '7', active: true });
    channel.receive({ id: 'c', name: 'Other', thread: '7', active: true });
    assert.equal(indicator.firstElementChild.textContent, 'Sam is typing');
    t.mock.timers.tick(3000);
    assert.equal(indicator.hidden, true);
});

test('presence lists distinct members and clears stale names on reconnect and disconnect', () => {
    const channel = {
        here(fn) { this.snapshot = fn; return this; },
        joining(fn) { this.join = fn; return this; },
        leaving(fn) { this.leave = fn; return this; },
    };
    const summary = {};
    const list = { replaceChildren(...items) { this.names = items.map(item => item.textContent); } };
    const presence = { ownerDocument: { createElement: () => ({}) }, querySelector: selector => selector === 'ul' ? list : summary };
    const clear = onlineMembers(channel, presence);
    const member = { id: '1', name: 'Sam' };
    channel.snapshot([member]);
    channel.join(member);
    channel.join({ id: '2', name: 'Alex' });
    assert.equal(summary.textContent, '2 online');
    assert.deepEqual(list.names, ['Alex', 'Sam']);
    channel.leave(member);
    assert.deepEqual(list.names, ['Alex']);
    channel.snapshot([member]);
    assert.deepEqual(list.names, ['Sam']);
    clear();
    assert.equal(presence.hidden, true);
    assert.deepEqual(list.names, []);
});
