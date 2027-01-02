import { CrepeBuilder } from '@milkdown/crepe/builder';
import { blockEdit } from '@milkdown/crepe/feature/block-edit';
import { linkTooltip } from '@milkdown/crepe/feature/link-tooltip';
import { listItem } from '@milkdown/crepe/feature/list-item';
import { placeholder } from '@milkdown/crepe/feature/placeholder';
import { table } from '@milkdown/crepe/feature/table';
import { toolbar } from '@milkdown/crepe/feature/toolbar';
import { topBar } from '@milkdown/crepe/feature/top-bar';
import { editorViewCtx } from '@milkdown/kit/core';
import { TextSelection } from '@milkdown/kit/prose/state';
import { replaceAll } from '@milkdown/kit/utils';
import { articleImages } from './article-images';
import { messageInput } from './message-input.mjs';
import './editor.css';

function only(...keys) {
    return builder => {
        for (const group of builder.build()) {
            group.items = group.items.filter(item => keys.includes(item.key));
        }
    };
}

// Select the text in a one-paragraph reply so the floating toolbar also works with Select All.
function selectReply(view, event) {
    if (!(event.ctrlKey || event.metaKey) || event.key !== 'a' || event.altKey || event.shiftKey) return false;
    const { doc, tr } = view.state;
    if (doc.childCount !== 1 || !doc.firstChild.isTextblock) return false;
    view.dispatch(tr.setSelection(TextSelection.create(doc, 1, doc.content.size - 1)));
    return true;
}

// Work in document positions, since formatting and links change Markdown offsets.
function mentionCursor(view) {
    const { empty, $from } = view.state.selection;
    if (!empty || $from.parent.type.spec.code || $from.marks().some(mark => mark.type.spec.code)) return;
    return {
        before: $from.parent.textBetween(0, $from.parentOffset, '', '\n'),
        after: $from.nodeAfter?.text ?? '',
        replace(length, text) {
            view.dispatch(view.state.tr.insertText(text, $from.pos - length, $from.pos).scrollIntoView());
            view.focus();
        },
    };
}

async function mount(container) {
    const { preset } = container.dataset;
    const field = container.querySelector('textarea');
    const visual = container.querySelector('.editor-visual');
    const modes = container.querySelector('.editor-modes');
    const label = field.labels[0];
    const initial = field.value;
    const editor = new CrepeBuilder({
        root: visual,
        defaultValue: initial,
        preserveSource: true,
        ariaLabelledBy: label?.id,
        ariaLabel: field.getAttribute('aria-label'),
        tabIndent: false,
        exclude: preset === 'article' ? ['Html', 'Footnote'] : ['Html', 'Footnote', 'Image'],
    }).addFeature(listItem).addFeature(linkTooltip).addFeature(table);

    if (!modes) editor.editor.use(messageInput);
    if (preset === 'article') editor.addFeature(blockEdit, { blockHandle: { shouldShow: () => false } });
    if (field.placeholder) editor.addFeature(placeholder, { text: field.placeholder, mode: 'doc' });
    if (container.dataset.toolbar === 'fixed') {
        editor.addFeature(topBar, {
            buildTopBar: preset === 'faq'
                ? only('bold', 'italic', 'bullet-list', 'ordered-list', 'link')
                : articleImages(editor.editor, field),
        });
    } else {
        editor.addFeature(toolbar, {
            buildToolbar: preset === 'compact' ? only('bold', 'italic', 'code', 'link') : undefined,
        });
    }

    await editor.create();
    const view = editor.editor.action(ctx => ctx.get(editorViewCtx));
    if (container.dataset.toolbar === 'floating') view.setProps({ handleKeyDown: selectReply });
    for (const attr of ['aria-invalid', 'aria-describedby', 'aria-controls', 'aria-autocomplete']) {
        if (field.hasAttribute(attr)) view.dom.setAttribute(attr, field.getAttribute(attr));
    }
    view.dom.setAttribute('aria-required', 'true');

    function read() {
        if (!field.hidden) return field.value;
        const markdown = editor.getMarkdown();
        // Don't count a serializer-added newline against the form's character limit.
        return markdown === field.value ? markdown : markdown.replace(/\n$/, '');
    }

    function focus() {
        if (field.hidden) view.focus();
        else field.focus();
    }

    function mode(isVisual) {
        visual.hidden = !isVisual;
        field.hidden = isVisual;
        field.required = !isVisual;
        for (const button of modes?.children ?? []) {
            button.setAttribute('aria-pressed', (button.dataset.mode === 'visual') === isVisual);
        }
    }

    field.ansletEditor = {
        read, focus,
        validationMessage(value = read()) {
            const name = label?.textContent || field.getAttribute('aria-label') || 'Message';
            if (!value.trim()) return name + ' is required.';
            if (field.maxLength >= 0 && value.length > field.maxLength) {
                return name + ' must have at most ' + field.maxLength.toLocaleString() + ' characters including Markdown.';
            }
            return '';
        },
        cursor: () => mentionCursor(view),
        clear() {
            field.value = '';
            // Start a fresh undo history after a successful send.
            editor.editor.action(replaceAll('', true));
            if (!modes) mode(true);
        },
    };

    // Keep the textarea as the successful form control, including for fetch submissions.
    field.form.addEventListener('submit', event => {
        if (field.matches(':disabled')) return;
        field.value = read();
        const message = field.ansletEditor.validationMessage(field.value);
        if (!message) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        window.AnsletForms.setError(field, message);
        window.AnsletForms.focusFirst(field);
    }, true);
    label?.addEventListener('click', event => {
        if (field.hidden) {
            event.preventDefault();
            focus();
        }
    });
    if (!modes) {
        // Let someone already typing in the fallback textarea finish their draft.
        const showEditor = () => {
            if (field.value !== initial) editor.setMarkdown(field.value, { addToHistory: false });
            mode(true);
        };
        if (document.activeElement === field) field.addEventListener('blur', showEditor, { once: true });
        else showEditor();
        return;
    }

    modes.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button || button.getAttribute('aria-pressed') === 'true') return;
        const isVisual = button.dataset.mode === 'visual';
        if (isVisual) editor.setMarkdown(field.value);
        else field.value = read();
        mode(isVisual);
        focus();
    });

    // Don't interrupt someone already typing while the editor assets load.
    mode(document.activeElement !== field && field.value === initial);
    modes.hidden = false;
}

for (const container of document.querySelectorAll('.anslet-editor')) {
    mount(container).catch(error => console.error('Anslet could not start the visual editor.', error));
}
