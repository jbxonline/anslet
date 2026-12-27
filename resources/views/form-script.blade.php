<script>
    (() => {
        let nextId = 0;
        let firstInvalid;

        function messageFor(field) {
            if (field.ansletEditor) return field.ansletEditor.validationMessage();
            if (!field.validity || field.validity.valid) return '';
            if (field.validity.customError) return field.validationMessage;
            const group = field.closest('[data-field-group]');
            const label = field.getAttribute('aria-label') || field.labels?.[0]?.textContent.trim() || field.name;
            if (field.validity.valueMissing) {
                return field.dataset.requiredMessage || group?.dataset.requiredMessage || label + ' is required.';
            }
            if (field.validity.rangeUnderflow) return label + ' must be at least ' + field.min + '.';
            if (field.validity.rangeOverflow) return label + ' must be at most ' + field.max + '.';
            if (field.dataset.formatMessage) return field.dataset.formatMessage;
            return label + ' — ' + field.validationMessage;
        }

        function setError(field, message) {
            const control = field.closest('[data-field-group]') || field;
            const descriptions = new Set((control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
            let tab = [...descriptions].map(id => document.getElementById(id)).find(node => node?.hasAttribute('data-field-error'));
            if (message) {
                if (!tab) {
                    tab = document.createElement('span');
                    tab.className = 'error';
                    tab.setAttribute('role', 'alert');
                    tab.setAttribute('data-field-error', '');
                    tab.id = 'form-error-' + ++nextId;
                    const anchor = control.closest('[data-control]') || control;
                    anchor.after(tab);
                    descriptions.add(tab.id);
                }
                if (tab.textContent !== message) tab.textContent = message;
            } else if (tab) {
                descriptions.delete(tab.id);
                tab.remove();
            }

            // Both modes describe the same draft and share a single tab.
            const visual = control.closest('.anslet-editor')?.querySelector('.ProseMirror');
            for (const element of [control, visual].filter(Boolean)) {
                if (message) element.setAttribute('aria-invalid', 'true');
                else element.removeAttribute('aria-invalid');
                if (descriptions.size) element.setAttribute('aria-describedby', [...descriptions].join(' '));
                else element.removeAttribute('aria-describedby');
            }
        }

        function focusFirst(control) {
            if (firstInvalid) return;
            firstInvalid = control;
            requestAnimationFrame(() => {
                const target = firstInvalid;
                firstInvalid = null;
                if (!target.isConnected) return;
                if (target.ansletEditor) target.ansletEditor.focus();
                else target.focus();
            });
        }

        document.addEventListener('invalid', event => {
            const field = event.target;
            if (!field.form || !field.getClientRects().length) return;
            event.preventDefault();
            setError(field, messageFor(field));
            focusFirst(field);
        }, true);

        function refresh({ target }) {
            const field = target.closest('.anslet-editor .ProseMirror')?.closest('.anslet-editor').querySelector('textarea') || target;
            if (!field.closest('[aria-invalid=true]')) return;
            // Let the editor read the DOM mutation before validating the Markdown.
            queueMicrotask(() => setError(field, messageFor(field)));
        }
        document.addEventListener('input', refresh);
        document.addEventListener('change', refresh);
        document.addEventListener('reset', ({ target }) => {
            for (const field of target.querySelectorAll('[aria-invalid=true]:not(.ProseMirror)')) setError(field, '');
        });

        window.AnsletForms = { setError, focusFirst };
        document.addEventListener('DOMContentLoaded', () => {
            for (const control of document.querySelectorAll('[aria-invalid=true]')) {
                const field = control.matches('[data-field-group]') ? control.querySelector('input:enabled, select:enabled') : control;
                if (field && !field.disabled && (field.ansletEditor || field.getClientRects().length)) {
                    focusFirst(field);
                    break;
                }
            }
        });
    })();
</script>
