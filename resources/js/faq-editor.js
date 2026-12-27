(() => {
    const field = document.getElementById('answer');
    const body = document.getElementById('answer-body');
    const toolbar = document.querySelector('#editor .tools');
    const dialog = document.getElementById('link-dialog');
    const url = document.getElementById('link-url');
    const remove = document.getElementById('remove-link');

    const { Squire, DOMPurify } = window;
    if (!Squire || !DOMPurify?.isSupported || !dialog.showModal) return;

    function sanitize(html) {
        return DOMPurify.sanitize(html, {
            ALLOWED_TAGS: body.dataset.tags.split(' '),
            ALLOWED_ATTR: ['href'],
            ALLOW_DATA_ATTR: false,
            ALLOW_ARIA_ATTR: false,
            ALLOWED_URI_REGEXP: /^(?:https?:\/\/|mailto:)/i,
            RETURN_DOM_FRAGMENT: true,
        });
    }

    const editor = new Squire(body, {
        blockTag: 'P',
        addLinks: false,
        sanitizeToDOMFragment: html => document.importNode(sanitize(html), true),
    });

    editor.setHTML(field.value);
    field.required = false;
    field.hidden = true;
    document.getElementById('editor').hidden = false;
    document.getElementById('answer-label').addEventListener('click', () => editor.focus());
    field.form.addEventListener('submit', () => {
        const answer = document.createElement('div');
        answer.append(sanitize(editor.getHTML()));
        // Switching list styles can leave empty lists on either side of the selection.
        for (const list of answer.querySelectorAll('ul, ol')) {
            if (!list.querySelector('li') && !list.textContent.trim()) list.remove();
        }
        field.value = answer.innerHTML;
    });

    const formats = {
        B: ['bold', 'removeBold'],
        I: ['italic', 'removeItalic'],
        UL: ['makeUnorderedList', 'removeList'],
        OL: ['makeOrderedList', 'removeList'],
    };

    function updateToolbar() {
        for (const button of toolbar.querySelectorAll('[aria-pressed]')) {
            button.setAttribute('aria-pressed', String(editor.hasFormat(button.dataset.format)));
        }
    }

    let selection;
    function editLink() {
        selection = editor.getSelection().cloneRange();
        const start = selection.startContainer;
        const link = (start.nodeType === Node.ELEMENT_NODE ? start : start.parentElement).closest('a');
        if (link) selection.selectNodeContents(link);
        dialog.querySelector('h2').textContent = link ? 'Edit link' : 'Insert link';
        remove.hidden = !link;
        url.value = link?.getAttribute('href') || '';
        dialog.returnValue = '';
        dialog.showModal();
        url.select();
    }

    remove.addEventListener('click', () => dialog.close('remove'));
    document.getElementById('cancel-link').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        editor.focus();
        editor.setSelection(selection);
        if (dialog.returnValue === 'apply') editor.makeLink(url.value);
        if (dialog.returnValue === 'remove') editor.removeLink();
        updateToolbar();
    });

    toolbar.addEventListener('mousedown', event => event.preventDefault());
    toolbar.addEventListener('click', event => {
        const format = event.target.closest('button')?.dataset.format;
        if (!format) return;
        if (format === 'A') return editLink();
        const [apply, removeFormat] = formats[format];
        editor.focus();
        editor[editor.hasFormat(format) ? removeFormat : apply]();
        updateToolbar();
    });
    body.addEventListener('keydown', event => {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            editLink();
        }
    });
    body.addEventListener('drop', event => event.preventDefault());
    editor.addEventListener('pathChange', updateToolbar);
})();
