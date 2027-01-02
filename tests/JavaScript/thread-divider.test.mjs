import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

const template = readFileSync(new URL('../../resources/views/sections/thread-divider.blade.php', import.meta.url), 'utf8');
const script = template.split('<script>')[1].split('</script>')[0];

function panes(localStorage) {
    let observer, pointer;
    const layout = {
        clientWidth: 1000,
        getBoundingClientRect() { return { left: 220, width: this.clientWidth }; },
        style: { setProperty(key, value) { this[key] = value; } },
        querySelector: () => null,
    };
    const divider = Object.assign(new EventTarget(), {
        parentElement: layout, offsetWidth: 13, dataset: { key: 'width' },
        setAttribute(key, value) { this[key] = String(value); },
        getAttribute(key) { return this[key]; },
        setPointerCapture(id) { pointer = id; },
        hasPointerCapture(id) { return id === pointer; },
    });
    class ResizeObserver {
        constructor(callback) { observer = callback; }
        observe() { observer(); }
    }
    const document = { currentScript: { previousElementSibling: divider } };
    runInNewContext(script, { document, ResizeObserver, localStorage });
    return {
        divider,
        width: () => layout.style['--chat-width'],
        resize(width) { layout.clientWidth = width; observer(); },
        dispatch(type, values) {
            divider.dispatchEvent(Object.assign(new Event(type), values));
        },
    };
}

test('dragging measures from the chat edge and remembers the split across threads', () => {
    const data = new Map();
    const storage = { getItem: key => data.get(key), setItem: (key, value) => data.set(key, value) };
    const chat = panes(storage);
    chat.dispatch('pointerdown', { button: 0, pointerId: 1, isPrimary: true });
    chat.dispatch('pointermove', { pointerId: 2, clientX: 620 });
    assert.equal(chat.width(), '58%');
    chat.dispatch('pointermove', { pointerId: 1, clientX: 620 });
    assert.equal(chat.width(), '40%');
    chat.dispatch('lostpointercapture');
    const next = panes(storage);
    assert.equal(next.width(), '40%');
    next.resize(600);
    assert.equal(next.width(), '47%');
    next.resize(1000);
    assert.equal(next.width(), '40%');
});

test('keyboard resizing respects both limits even when storage is disabled', () => {
    const chat = panes();
    const press = key => chat.dispatch('keydown', { key });
    press('Home');
    press('ArrowLeft');
    assert.equal(chat.width(), '28%');
    press('ArrowRight');
    assert.equal(chat.divider['aria-valuenow'], '30');
    press('End');
    press('ArrowRight');
    assert.equal(chat.width(), '72%');
});
