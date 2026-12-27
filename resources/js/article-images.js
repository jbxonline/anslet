import { editorViewCtx } from '@milkdown/kit/core';
import { Plugin, PluginKey } from '@milkdown/kit/prose/state';
import { Decoration, DecorationSet } from '@milkdown/kit/prose/view';
import { $prose } from '@milkdown/kit/utils';
import { uploadImage } from './image-upload';
import { imageView } from './image-view';

function describeSize(bytes) {
    return Math.max(1, Math.round(bytes / 1024)).toLocaleString() + ' KB';
}

export function articleImages(editor, field) {
    const dialog = document.getElementById('article-image');
    const status = document.getElementById('image-status');
    const key = new PluginKey('articleUploads');
    const buttons = field.form.querySelectorAll('[data-mode], [name=published]');
    let pending = 0;

    function message(text, failed = false) {
        status.hidden = false;
        status.classList.toggle('error', failed);
        status.textContent = text;
    }

    field.form.addEventListener('submit', event => {
        if (pending) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    async function upload(files) {
        pending++;
        for (const button of buttons) button.disabled = true;
        message('Optimizing and uploading…');
        const images = [];
        const failures = [];
        let original = 0;
        let saved = 0;
        try {
            for (const file of files) {
                try {
                    const { src, size } = await uploadImage(field, file);
                    images.push(src);
                    original += file.size;
                    saved += size;
                } catch (error) {
                    failures.push(error.message || 'Could not upload this image. Try again.');
                }
            }
            const sizes = describeSize(saved) + (original > saved ? ' (from ' + describeSize(original) + ')' : '');
            if (failures.length) message([...new Set(failures)].join(' '), true);
            else message('Uploaded ' + sizes + '. In Visual, drag a corner to resize or double-click the image to edit its description.');
            return images;
        } finally {
            pending--;
            if (!pending) for (const button of buttons) button.disabled = false;
        }
    }

    async function insert(view, files, position) {
        const { doc, tr } = view.state;
        if (doc.resolve(position).parent.type.spec.code) {
            message('Place the cursor outside the code block to add an image.', true);
            return;
        }

        // The decoration follows edits while the file is in flight and never enters the Markdown.
        const id = Symbol();
        const marker = document.createElement('span');
        marker.className = 'image-uploading';
        marker.textContent = 'Uploading…';
        view.dispatch(tr.setMeta(key, { add: Decoration.widget(position, marker, { id, side: -1 }) }));
        const sources = await upload(files);
        const { state } = view;
        const [point] = key.getState(state).find(undefined, undefined, spec => spec.id === id);
        if (!point) {
            message('The insertion point was deleted. Add the image again.', true);
            return;
        }
        const nodes = sources.map(src => state.schema.nodes.image.create({ src, alt: '' }));
        view.dispatch(state.tr.insert(point.from, nodes).setMeta(key, { remove: point }));
    }

    function transferFiles(event) {
        return Array.from((event.clipboardData ?? event.dataTransfer)?.files ?? []);
    }

    async function insertMarkdown(event) {
        const files = transferFiles(event);
        if (!files.length) return;
        event.preventDefault();
        if (field.readOnly) return;
        const { selectionStart, selectionEnd } = field;
        field.readOnly = true;
        try {
            const sources = await upload(files);
            if (!sources.length) return;
            const text = sources.map(src => '![](' + src + ')').join('\n');
            field.setRangeText(text, selectionStart, selectionEnd, 'end');
            field.dispatchEvent(new Event('input', { bubbles: true }));
            field.focus();
        } finally {
            field.readOnly = false;
        }
    }

    field.addEventListener('paste', insertMarkdown);
    field.addEventListener('dragover', event => {
        if (event.dataTransfer.types.includes('Files')) event.preventDefault();
    });
    field.addEventListener('drop', insertMarkdown);

    function transfer(view, event) {
        const files = transferFiles(event);
        if (!files.length || view.dragging) return false;
        event.preventDefault();
        const drop = event.type === 'drop' && view.posAtCoords({ left: event.clientX, top: event.clientY });
        insert(view, files, drop?.pos ?? view.state.selection.from)
            .catch(() => message('Could not insert the image. Try adding it again.', true));
        return true;
    }

    function open(view, existing, pos) {
        const form = dialog.querySelector('form');
        const { image, src, alt } = form.elements;
        form.reset();
        form.querySelector('[data-source]').hidden = !!existing;
        dialog.querySelector('h2').textContent = existing ? 'Edit image' : 'Insert image';
        const submit = form.querySelector('[value=insert]');
        submit.textContent = existing ? 'Apply' : 'Insert image';
        submit.disabled = image.disabled = false;
        alt.value = existing?.attrs.alt ?? '';
        src.required = !existing;
        src.disabled = !!existing;
        image.onchange = () => {
            src.disabled = image.files.length > 0;
            if (src.disabled) {
                src.value = '';
                window.AnsletForms.setError(src, '');
            }
        };
        form.querySelector('[data-cancel]').onclick = () => dialog.close();
        form.onsubmit = async function save(event) {
            event.preventDefault();
            if (submit.disabled) return;
            let source = src.value;
            if (image.files.length) {
                if (view.state.selection.$from.parent.type.spec.code) {
                    dialog.close();
                    message('Place the cursor outside the code block to add an image.', true);
                    view.focus();
                    return;
                }
                submit.disabled = image.disabled = true;
                submit.textContent = 'Uploading…';
                [source] = await upload([...image.files]);
                if (!dialog.open || form.onsubmit !== save) return;
                submit.disabled = image.disabled = false;
                submit.textContent = 'Insert image';
                if (!source) {
                    status.hidden = true;
                    window.AnsletForms.setError(image, status.textContent);
                    image.focus();
                    return;
                }
            }
            dialog.close();
            const { state } = view;
            if (existing) view.dispatch(state.tr.setNodeAttribute(pos, 'alt', alt.value));
            else {
                const node = state.schema.nodes.image.create({ src: source, alt: alt.value });
                view.dispatch(image.files.length ? state.tr.insert(state.selection.from, node) : state.tr.replaceSelectionWith(node));
            }
            view.focus();
        };
        dialog.showModal();
        if (existing) alt.focus();
    }

    editor.use($prose(() => new Plugin({
        key,
        state: {
            init: () => DecorationSet.empty,
            apply(tr, decorations) {
                const action = tr.getMeta(key);
                if (action?.remove) decorations = decorations.remove([action.remove]);
                decorations = decorations.map(tr.mapping, tr.doc);
                return action?.add ? decorations.add(tr.doc, [action.add]) : decorations;
            },
        },
        props: {
            decorations: state => key.getState(state),
            nodeViews: { image: (node, view, pos) => imageView(field.dataset.uploadUrl, node, view, pos) },
            handleDOMEvents: { drop: transfer, paste: transfer },
            handleDoubleClickOn(view, _pos, node, nodePos, event) {
                if (node.type.name !== 'image' || event.target.closest('.image-resize')) return false;
                open(view, node, nodePos);
                return true;
            },
        },
    })));

    return builder => builder.getGroup('insert').addItem('image', {
        label: 'Insert image',
        icon: '<svg viewBox="0 0 24 24"><path d="M3 3h18v18H3zm2 2v14h14V5zm1 12 4-5 3 3 2-2 3 4z"/><circle cx="15" cy="9" r="2"/></svg>',
        active: () => false,
        onRun(ctx) {
            const view = ctx.get(editorViewCtx);
            const { node, from } = view.state.selection;
            open(view, node?.type.name === 'image' ? node : null, from);
        },
    });
}
