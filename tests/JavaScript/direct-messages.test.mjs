import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

const template = readFileSync(new URL('../../resources/views/direct/script.blade.php', import.meta.url), 'utf8');
const script = template.split('<script>')[1].split('</script>')[0];

test('people search ignores stale responses and returns to recent contacts when cleared', async () => {
    const input = new EventTarget();
    const form = Object.assign(new EventTarget(), { querySelector: () => input });
    const list = {
        replaceChildren() { this.innerHTML = ''; },
        querySelectorAll: () => [],
        contains: () => false,
    };
    const directory = Object.assign(new EventTarget(), {
        dataset: { url: 'https://example.test/messages/direct', section: '7' },
        querySelector: selector => selector === 'form' ? form : list,
        closest: () => null,
    });
    const document = Object.assign(new EventTarget(), { querySelectorAll: () => [directory] });
    const requests = [];
    const fetch = (url, { signal }) => new Promise(resolve => {
        requests.push({ query: url.searchParams.get('query'), signal, reply: html => resolve({ ok: true, json: () => ({ html }) }) });
    });
    let refresh, recent;
    runInNewContext(script, {
        document, window: { fetch }, fetch, URL, AbortController, clearTimeout,
        setTimeout(callback) { refresh = callback; },
        setInterval(callback) { recent = callback; },
    });
    document.dispatchEvent(new Event('DOMContentLoaded'));

    function search(query) {
        input.value = query;
        input.dispatchEvent(new Event('input'));
        return refresh();
    }

    const first = search('jo');
    const second = search('josé');
    recent();
    assert.equal(requests.length, 2);
    assert.equal(requests[0].signal.aborted, true);
    assert.equal(requests[1].query, 'josé');
    requests[1].reply('José');
    await second;
    requests[0].reply('Jo');
    await first;
    assert.equal(list.innerHTML, 'José');

    const cleared = search('');
    assert.equal(requests[2].query, null);
    requests[2].reply('Recent conversations');
    await cleared;
    assert.equal(list.innerHTML, 'Recent conversations');

    const previous = refresh;
    document.dispatchEvent(new CustomEvent('anslet:direct', { detail: '8' }));
    assert.equal(refresh, previous);
    document.dispatchEvent(new CustomEvent('anslet:direct', { detail: '7' }));
    const unread = refresh();
    requests[3].reply('José · 1 unread');
    await unread;
    assert.equal(list.innerHTML, 'José · 1 unread');
});
