import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

test('reordering the dashboard keeps each set of ticket boxes under its section', () => {
    class HTMLAnchorElement {
        constructor(href, parentElement) {
            this.href = href;
            this.parentElement = parentElement;
        }
        get nextElementSibling() {
            const { children } = this.parentElement;
            return children[children.indexOf(this) + 1];
        }
        matches() { return false; }
    }
    const group = () => ({
        children: [],
        append(...items) {
            this.children = this.children.filter(child => !items.includes(child)).concat(items);
        },
    });
    const sections = group();
    const channels = group();
    const home = new HTMLAnchorElement('/home', sections);
    const direct = new HTMLAnchorElement('/direct-support', sections);
    const billing = new HTMLAnchorElement('/billing', sections);
    const channel = new HTMLAnchorElement('/development', channels);
    const boxes = name => ({ name, matches: selector => selector === '.ticket-boxes' });
    const directBoxes = boxes('Direct Support');
    const billingBoxes = boxes('Billing');
    sections.append(home, billing, billingBoxes, direct, directBoxes);
    channels.append(channel);

    const menu = { querySelectorAll: () => [home, billing, direct, channel] };
    const document = { querySelector: () => menu };
    const body = {};
    const source = readFileSync(new URL('../../resources/views/sections/reorder.blade.php', import.meta.url), 'utf8');
    const script = source.slice(source.indexOf('function syncMenu()'), source.indexOf('async function move('));
    const syncMenu = runInNewContext(script + '\nsyncMenu', { document, body, HTMLAnchorElement });

    function reorder(...links) {
        body.rows = links.map(link => ({ querySelector: () => link }));
        syncMenu();
        return sections.children.map(item => item.href ?? item.name);
    }

    assert.deepEqual(reorder(home, billing, direct, channel),
        ['/home', '/billing', 'Billing', '/direct-support', 'Direct Support']);
    assert.deepEqual(reorder(home, direct, billing, channel),
        ['/home', '/direct-support', 'Direct Support', '/billing', 'Billing']);
    assert.deepEqual(channels.children, [channel]);
});
