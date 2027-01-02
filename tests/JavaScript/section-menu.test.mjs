import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

const template = readFileSync(new URL('../../resources/views/section-menu.blade.php', import.meta.url), 'utf8');
const script = template.split('<script>')[1].split('</script>')[0];

function loadMenu(localStorage) {
    const group = id => Object.assign(new EventTarget(), { id, open: false, dataset: { key: id } });
    const sections = group('section-list');
    const channels = group('channel-list');
    const direct = group('direct-list-5');
    const mobile = new EventTarget();
    const document = Object.assign(new EventTarget(), {
        documentElement: { dataset: { navigation: 'full' }, classList: { contains: () => false } },
        querySelectorAll: () => [sections, channels, direct],
    });
    runInNewContext(script, { document, window: new EventTarget(), matchMedia: () => mobile, localStorage });
    return { sections, channels, direct, mobile };
}

test('Sections, Channels and Direct Messages remember independent choices across pages and mobile layouts', () => {
    const data = new Map();
    const storage = { getItem: key => data.get(key), setItem: (key, value) => data.set(key, value) };
    const first = loadMenu(storage);
    assert.ok(first.sections.open && first.channels.open && first.direct.open);
    first.sections.open = false;
    first.sections.dispatchEvent(new Event('toggle'));

    const { sections, channels, direct, mobile } = loadMenu(storage);
    assert.equal(sections.open, false);
    assert.equal(channels.open, true);
    assert.equal(direct.open, true);
    direct.open = false;
    direct.dispatchEvent(new Event('toggle'));
    assert.equal(loadMenu(storage).direct.open, false);
    mobile.matches = true;
    mobile.dispatchEvent(new Event('change'));
    assert.equal(sections.open, true);
    assert.equal(channels.open, false);
    assert.equal(direct.open, false);
    sections.dispatchEvent(new Event('toggle'));
    channels.dispatchEvent(new Event('toggle'));
    sections.dispatchEvent(Object.assign(new Event('keydown'), { key: 'Escape' }));
    assert.equal(sections.open, true);

    mobile.matches = false;
    mobile.dispatchEvent(new Event('change'));
    assert.equal(sections.open, false);
    assert.equal(channels.open, true);
    assert.equal(direct.open, false);
});
