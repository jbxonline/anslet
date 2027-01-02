import { parserCtx } from '@milkdown/kit/core';
import { sanitizeLinkHref } from '@milkdown/kit/preset/commonmark';
import { chainCommands, exitCode, liftEmptyBlock, newlineInCode, splitBlock } from '@milkdown/kit/prose/commands';
import { InputRule } from '@milkdown/kit/prose/inputrules';
import { keymap } from '@milkdown/kit/prose/keymap';
import { splitListItem } from '@milkdown/kit/prose/schema-list';
import { Plugin, TextSelection } from '@milkdown/kit/prose/state';
import { $inputRule, $prose } from '@milkdown/kit/utils';

// Enter sends a chat message. Give Shift+Enter the usual block editing
// commands in lists and quotes, while keeping soft breaks in ordinary text.
function messageLineBreak(state, dispatch) {
    const { $from, $to } = state.selection;
    const { list_item: item, blockquote, paragraph, heading } = state.schema.nodes;
    if (!$from.sameParent($to)) return false;
    if ($from.parent.type.spec.code) {
        if (state.selection.empty && !$from.nodeAfter && $from.parent.textContent.endsWith('\n')) {
            return exitCode(state, tr => dispatch(tr.delete($from.pos - 1, $from.pos)));
        }
        return newlineInCode(state, dispatch);
    }
    if ($from.parent.type === heading) return splitBlock(state, dispatch);
    if ($from.parent.type !== paragraph || ![item, blockquote].includes($from.node(-1).type)) return false;
    return chainCommands(splitListItem(item), liftEmptyBlock, splitBlock)(state, dispatch);
}

// A soft break is an inline node (\uFFFC in input rules). Crepe's block
// shortcuts normally match only at the beginning of a paragraph.
function blockAfterBreak(ctx) {
    return new InputRule(/\uFFFC((?:[>+*-]|\d{1,9}\.|#{1,6}|```[^\s`]*) )$/, (state, [, marker], start, end) => {
        const { hardbreak, paragraph } = state.schema.nodes;
        if (state.doc.nodeAt(start)?.type !== hardbreak || state.doc.resolve(start).parent.type !== paragraph) return null;
        const block = ctx.get(parserCtx)(marker).firstChild;
        const tr = state.tr.replaceWith(start, end, block);
        // Prefer the new block even if Crepe has left a trailing paragraph below it.
        return tr.setSelection(TextSelection.near(tr.doc.resolve(start + 1))).scrollIntoView();
    }, { inCodeMark: false });
}

// Crepe handles emphasis, strike, code and block shortcuts. Add [label](url)
// as an input rule too, so Backspace can undo the conversion in one step.
function messageLink() {
    return new InputRule(
        /(?<![!\\])\[([^\[\]\n\uFFFC]+)\]\(((?:[^\s()]|\([^\s()]*\))+)\)$/u,
        (state, [, label, url], start, end) => {
            const href = sanitizeLinkHref(url);
            if (!href || !label.trim()) return null;
            // Keep the label's existing formatting and remove just the delimiters and URL.
            return state.tr.delete(start + 1 + label.length, end)
                .delete(start, start + 1)
                .addMark(start, start + label.length, state.schema.marks.link.create({ href }));
        },
        { inCodeMark: false },
    );
}

function messageTextInput(ctx) {
    return (view, from, to, text, insert) => {
        if (view.composing || !/[*_`~)]|^(?:[>+-]|\d+\.|#{1,6}) /.test(text)) return false;
        const $from = view.state.doc.resolve(from);
        const marks = view.state.storedMarks ?? $from.marks();
        if ($from.parent.type.spec.code || marks.some(mark => mark.type.spec.code)) return false;

        // Keep Markdown literal inside a code span until the closing backtick arrives.
        const before = $from.parent.textBetween(0, $from.parentOffset, '', '\n');
        if (text !== '`' && /(?<![\\`])`[^`\n]*$/.test(before)) {
            view.dispatch(insert());
            return true;
        }

        // A keyboard can insert a complete shortcut in one input event. Crepe's
        // single-character rules expect all but the last character to exist already.
        if (text.length === 1) return false;
        const doc = ctx.get(parserCtx)(text);
        const block = doc?.childCount === 1 && doc.firstChild;
        const paragraph = view.state.schema.nodes.paragraph;
        if (block && block.type !== paragraph && $from.parent.type === paragraph && !$from.parent.content.size) {
            const tr = view.state.tr.replaceWith($from.before(), $from.after(), block);
            const end = tr.doc.resolve($from.before() + block.nodeSize);
            view.dispatch(tr.setSelection(TextSelection.near(end, -1)).scrollIntoView());
        } else if (block && block.type === paragraph && block.children.some(node => node.marks.length)) {
            // The Markdown parser trims outside spaces. Keep them around the formatted text.
            const start = from + text.length - text.trimStart().length;
            view.dispatch(insert().replaceWith(start, from + text.trimEnd().length, block.content));
        } else {
            view.dispatch(insert());
        }
        return true;
    };
}

export const messageInput = [
    $inputRule(blockAfterBreak),
    $inputRule(messageLink),
    $prose(() => keymap({ 'Shift-Enter': messageLineBreak })),
    $prose(ctx => new Plugin({ props: { handleTextInput: messageTextInput(ctx) } })),
];
