import assert from 'node:assert/strict';
import test from 'node:test';
import { Editor, editorStateCtx, editorViewCtx } from '@milkdown/kit/core';
import { trailing } from '@milkdown/kit/plugin/trailing';
import { commonmark } from '@milkdown/kit/preset/commonmark';
import { gfm } from '@milkdown/kit/preset/gfm';
import { undoInputRule } from '@milkdown/kit/prose/inputrules';
import { getMarkdown } from '@milkdown/kit/utils';
import { messageInput } from '../../resources/js/message-input.mjs';

// Run the editor's actual input rules and keymaps without mounting a browser view.
async function composer(t) {
    const editor = await Editor.make().enableView(false).use(commonmark).use(trailing).use(gfm).use(messageInput).create();
    t.after(() => editor.destroy());
    const view = /** @type {import('@milkdown/kit/prose/view').EditorView} */ ({
        get state() { return editor.ctx.get(editorStateCtx); },
        dispatch: tr => view.state.apply(tr),
    });
    editor.ctx.inject(editorViewCtx, view);

    function input(text) {
        const { from, to } = view.state.selection;
        const insert = () => view.state.tr.insertText(text, from, to);
        if (!view.state.plugins.some(p => p.props.handleTextInput?.(view, from, to, text, insert))) view.dispatch(insert());
    }

    return {
        view, input,
        type(text) {
            for (const character of text) input(character);
        },
        shiftEnter() {
            const key = /** @type {KeyboardEvent} */ ({ key: 'Enter', shiftKey: true });
            assert.ok(view.state.plugins.some(p => p.props.handleKeyDown?.(view, key)));
        },
        markdown: () => editor.action(getMarkdown()).trimEnd(),
    };
}

test('inline Markdown formats as soon as the delimiter closes and serializes for sending', async t => {
    const { type, input, view, markdown } = await composer(t);
    type('**bold*');
    assert.equal(view.state.doc.textContent, '**bold*');
    type('* _italic_ ~~old~~ `**literal**`');
    input(' **together** ');
    type('end');
    assert.equal(view.state.doc.textContent, 'bold italic old **literal** together end');
    assert.equal(markdown(), '**bold** _italic_ ~~old~~ `**literal**` **together** end');
});

test('typed links keep the label, support Backspace and exclude images and unsafe links', async t => {
    const { type, view, markdown } = await composer(t);
    const link = '[guide](https://example.test/a_(b))';
    type('Read ' + link);
    assert.equal(view.state.doc.textContent, 'Read guide');
    assert.equal(view.state.doc.firstChild.lastChild.marks[0].attrs.href, 'https://example.test/a_(b)');
    assert.ok(undoInputRule(view.state, view.dispatch));
    assert.equal(view.state.doc.textContent, 'Read ' + link);
    const literal = ' ![image](https://example.test/a) [bad](javascript:alert(1))';
    type(literal);
    assert.ok(view.state.doc.textContent.endsWith(literal));
    assert.ok(markdown().includes('\\[bad]'));
});

for (const [marker, next, block] of [
    ['* ', '* ', 'bullet_list'],
    ['1. ', '2. ', 'ordered_list'],
    ['> ', '>\n> ', 'blockquote'],
]) {
    test(`Shift+Enter continues “${marker.trim()}” and exits on an empty line`, async t => {
        const { type, view, shiftEnter, markdown } = await composer(t);
        type(marker + 'one');
        shiftEnter();
        type('two');
        assert.equal(view.state.doc.firstChild.type.name, block);
        assert.equal(view.state.doc.firstChild.childCount, 2);
        shiftEnter();
        shiftEnter();
        type('outside');
        assert.equal(view.state.selection.$from.depth, 1);
        assert.equal(markdown(), marker + 'one\n' + next + 'two\n\noutside');
    });
}

test('a whole list item entered at once is ready to continue', async t => {
    const { input, type, shiftEnter, markdown } = await composer(t);
    input('1. one');
    shiftEnter();
    type('two');
    assert.equal(markdown(), '1. one\n2. two');
});

test('ordinary Shift+Enter keeps a single line break and accepts a list shortcut on the next line', async t => {
    const { type, shiftEnter, markdown } = await composer(t);
    type('one');
    shiftEnter();
    type('two');
    shiftEnter();
    type('- first');
    assert.equal(markdown(), 'one\\\ntwo\n\n- first');
    shiftEnter();
    shiftEnter();
    type('outside');
    shiftEnter();
    type('> quoted');
    assert.ok(markdown().endsWith('outside\n\n> quoted'));
});

test('Shift+Enter adds a literal code line and leaves the fenced block on a blank line', async t => {
    const { type, shiftEnter, markdown } = await composer(t);
    type('```js first');
    shiftEnter();
    type('**example**');
    shiftEnter();
    shiftEnter();
    type('outside');
    assert.equal(markdown(), '```js\nfirst\n**example**\n```\n\noutside');
});
