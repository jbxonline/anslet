@use('Anslet\Http\Controllers\IconAssetController')
<script>
    (() => {
        const suggestions = ['house', 'circle-question', 'book-open', 'file-lines', 'comments', 'hashtag', 'headset', 'life-ring',
            'circle-info', 'lightbulb', 'graduation-cap', 'users', 'bullhorn', 'message', 'ticket', 'book',
            'bookmark', 'folder', 'star', 'heart', 'gear', 'bell', 'envelope', 'rocket'];
        const normalize = text => text.toLowerCase().replace(/[-_]+/g, ' ').trim();
        const byName = new Map();
        let catalog;

        async function loadIcons() {
            const response = await fetch(@js(IconAssetController::url('catalog.json')), { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error();
            const icons = await response.json();
            for (const icon of icons) {
                icon.terms = normalize([icon.name, icon.label, ...icon.aliases, icon.keywords].join(' '));
                byName.set(icon.name, icon);
                for (const alias of icon.aliases) byName.set(alias, icon);
            }
            const priority = icon => suggestions.includes(icon.name) ? suggestions.indexOf(icon.name) : suggestions.length + Number(icon.brand);
            return icons.sort((a, b) => priority(a) - priority(b) || a.label.localeCompare(b.label));
        }

        function glyph(icon) {
            const span = document.createElement('span');
            span.className = icon.brand ? 'icon-brand' : 'icon-solid';
            span.setAttribute('aria-hidden', 'true');
            span.textContent = icon.glyph;
            return span;
        }

        function setup(picker) {
            const trigger = picker.querySelector('.icon-trigger');
            const input = picker.querySelector('[data-icon-input]');
            const colorInput = picker.querySelector('[data-color-input]');
            const defaults = [...picker.querySelectorAll('template[data-default]')];
            const original = picker.querySelector('template[data-original]')?.content.querySelector('svg');
            const dialog = picker.querySelector('dialog');
            const search = dialog.querySelector('input[type=search]');
            const swatches = [...dialog.querySelectorAll('.icon-colors button')];
            const custom = dialog.querySelector('input[type=color]');
            const grid = dialog.querySelector('.icon-results');
            const status = dialog.querySelector('[role=status]');
            const prev = dialog.querySelector('[data-previous]');
            const next = dialog.querySelector('[data-next]');
            const pageSize = 24;
            let icons, matches, offset, name, color;

            function preview(target, value, tint) {
                const field = input.form.elements.namedItem(picker.dataset.dependsOn);
                const key = field?.type === 'checkbox' && !field.checked ? '' : field?.value;
                const fallback = defaults.find(item => item.dataset.default === key) ?? defaults[0];
                const svg = value && original ? original : fallback.content.querySelector('svg');
                const icon = byName.get(value) ?? byName.get(svg.dataset.icon);
                const actualColor = (tint || fallback.dataset.color).toLowerCase();
                const swatch = swatches.find(button => button.value === actualColor);
                const tile = target.querySelector('.icon');
                tile.classList.toggle('colored-icon', !!actualColor);
                tile.style.setProperty('--icon-color', actualColor);
                tile.replaceChildren(icon ? glyph(icon) : svg.cloneNode(true));
                const label = icon?.label ?? svg.dataset.icon.replaceAll('-', ' ').replace(/\b\w/g, c => c.toUpperCase());
                const detail = target === dialog ? swatch?.title || actualColor.toUpperCase() : '';
                const suffix = detail || (!value && !tint ? 'Default' : '');
                target.querySelector('[data-icon-label]').textContent = suffix ? label + ' · ' + suffix : label;
                return { selected: icon?.name ?? svg.dataset.icon, actualColor, swatch };
            }

            function selection() {
                const { selected, actualColor, swatch } = preview(dialog, name, color);
                for (const button of grid.children) button.setAttribute('aria-pressed', button.value === selected);
                for (const button of swatches) button.setAttribute('aria-pressed', button === swatch);
                custom.value = actualColor || getComputedStyle(picker).getPropertyValue('--accent-light').trim();
                custom.parentElement.classList.toggle('chosen', !!actualColor && !swatch);
                custom.parentElement.style.setProperty('--custom', swatch ? '' : actualColor);
            }

            function draw() {
                grid.replaceChildren();
                for (const icon of matches.slice(offset, offset + pageSize)) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.value = icon.name;
                    button.title = icon.label;
                    button.setAttribute('aria-label', icon.label);
                    button.append(glyph(icon));
                    button.onclick = () => { name = icon.name; selection(); };
                    grid.append(button);
                }
                prev.disabled = offset === 0;
                next.disabled = offset + pageSize >= matches.length;
                const range = (offset + 1) + '–' + (offset + grid.children.length);
                const total = matches.length.toLocaleString() + (matches.length === 1 ? ' icon' : ' icons');
                status.textContent = matches.length > pageSize ? range + ' of ' + total : matches.length ? total : 'No matching icons';
                selection();
            }

            function filter() {
                if (!icons) return;
                const query = normalize(search.value.replace(/^fa-/i, ''));
                const words = query.split(/\s+/);
                const rank = icon => {
                    const title = normalize(icon.name);
                    if (title === query || icon.aliases.some(alias => normalize(alias) === query)) return 0;
                    if (title.startsWith(query)) return 1;
                    return title.includes(query) ? 2 : 3;
                };
                matches = query ? icons.filter(icon => words.every(word => icon.terms.includes(word)))
                    .sort((a, b) => rank(a) - rank(b)) : icons;
                offset = 0;
                draw();
            }

            function refresh() {
                preview(trigger, input.value, colorInput.value);
            }

            trigger.onclick = async () => {
                name = input.value;
                color = colorInput.value;
                search.value = '';
                grid.replaceChildren();
                prev.disabled = next.disabled = true;
                status.textContent = 'Loading icons…';
                selection();
                dialog.showModal();
                try {
                    icons = await (catalog ??= loadIcons());
                    filter();
                } catch {
                    catalog = null;
                    status.textContent = 'Could not load icons. Reopen to retry.';
                }
            };
            search.oninput = filter;
            search.onkeydown = event => {
                if (event.key === 'Enter' || event.key === 'ArrowDown') {
                    event.preventDefault();
                    grid.firstElementChild?.focus();
                }
            };
            prev.onclick = () => { offset -= pageSize; draw(); };
            next.onclick = () => { offset += pageSize; draw(); };
            for (const button of swatches) button.onclick = () => { color = button.value; selection(); };
            custom.oninput = () => { color = custom.value; selection(); };
            dialog.querySelector('[data-reset]').onclick = () => {
                name = color = search.value = '';
                if (icons) filter();
                else selection();
            };
            dialog.querySelector('[data-cancel]').onclick = () => dialog.close();
            dialog.querySelector('[data-apply]').onclick = () => {
                input.value = name;
                colorInput.value = color;
                refresh();
                window.AnsletForms?.setError(trigger, '');
                dialog.close();
            };
            // Section type radios can live outside their owning form.
            document.addEventListener('change', ({ target }) => {
                if (target.name && target.form === input.form && target.name === picker.dataset.dependsOn) refresh();
            });
            input.form.addEventListener('reset', () => queueMicrotask(refresh));
            refresh();
            picker.hidden = false;
        }

        document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('.icon-picker').forEach(setup));
    })();
</script>
