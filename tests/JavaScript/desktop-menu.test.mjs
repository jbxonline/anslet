import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

const template = readFileSync(new URL('../../resources/views/desktop/menu-toggle.blade.php', import.meta.url), 'utf8');
const script = template.split('<script>')[1].split('</script>')[0];

function loadMenu(localStorage, key = 'anslet.desktop.menu./help/:1') {
    const root = { dataset: { navigation: 'full' } };
    const events = {};
    const button = {
        dataset: { key },
        hidden: true,
        setAttribute(name, value) { this[name] = value; },
        addEventListener(name, handler) { events[name] = handler; },
    };
    const document = { documentElement: root, getElementById: () => button };
    const window = { addEventListener(name, handler) { events[name] = handler; } };
    runInNewContext(script, { document, window, localStorage });
    return { button, events, root };
}

test('the desktop menu starts full and restores the user’s choice across pages and history', () => {
    const data = new Map();
    const storage = { getItem: key => data.get(key), setItem: (key, value) => data.set(key, value) };
    const first = loadMenu(storage);
    assert.equal(first.button.hidden, false);
    assert.equal(first.root.dataset.navigation, 'full');
    assert.equal(first.button['aria-expanded'], 'true');
    first.events.click();
    assert.equal(first.root.dataset.navigation, 'collapsed');
    assert.equal(first.button['aria-expanded'], 'false');
    assert.equal(first.button['aria-label'], 'Expand section menu');

    const next = loadMenu(storage);
    assert.equal(next.root.dataset.navigation, 'collapsed');
    assert.equal(loadMenu(storage, 'anslet.desktop.menu./help/:2').root.dataset.navigation, 'full');
    next.events.click();
    first.events.pageshow({ persisted: true });
    assert.equal(first.root.dataset.navigation, 'full');
    assert.equal(first.button['aria-label'], 'Collapse section menu');
});

test('desktop navigation remains usable when storage is blocked', () => {
    const { root, events } = loadMenu(undefined);
    events.click();
    assert.equal(root.dataset.navigation, 'collapsed');
    events.click();
    assert.equal(root.dataset.navigation, 'full');
});
