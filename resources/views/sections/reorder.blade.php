<script>
    (() => {
        if (!window.fetch) return;

        const panel = document.currentScript.closest('.section-list');
        const body = panel.querySelector('tbody');
        const status = panel.querySelector('.order-status');
        const first = body.querySelector('.section-pin') ? 1 : 0;
        let saving = false;
        let cancelDrag = null;

        panel.classList.add('reorderable');
        body.querySelectorAll('.section-handle, .section-pin').forEach(control => control.hidden = false);

        function syncMenu() {
            const menu = document.querySelector('.section-menu');
            if (!menu) return;

            const links = new Map(Array.from(menu.querySelectorAll('a'), link => [link.href, link]));
            for (const row of body.rows) {
                const link = links.get(row.querySelector('.section-name a')?.href);
                if (!(link instanceof HTMLAnchorElement)) continue;

                const boxes = link.nextElementSibling;
                if (boxes?.matches('.ticket-boxes')) link.parentElement.append(link, boxes);
                else link.parentElement.append(link);
            }
        }

        async function move(row, index) {
            const from = row.sectionRowIndex;
            if (index === from || index < first || index >= body.rows.length || saving) return;

            const next = row.nextElementSibling;
            const handle = row.querySelector('.section-handle');
            body.insertBefore(row, index < from ? body.rows[index] : body.rows[index].nextElementSibling);
            handle.focus({ preventScroll: true });
            row.scrollIntoView({ block: 'nearest' });

            saving = true;
            body.setAttribute('aria-busy', 'true');
            status.classList.remove('error');
            status.textContent = 'Saving…';
            const response = await fetch(@js(route('anslet.sections.reorder')), {
                method: 'PUT',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': @js(csrf_token()),
                },
                body: JSON.stringify({ order: Array.from(body.rows, item => item.dataset.sectionId) }),
            }).catch(() => null);
            saving = false;
            body.removeAttribute('aria-busy');

            if (response?.status === 204) {
                syncMenu();
                status.textContent = 'Order saved';
            } else {
                const focused = document.activeElement === handle;
                body.insertBefore(row, next);
                if (focused) handle.focus();
                status.classList.add('error');
                status.textContent = 'Couldn’t save the order. Refresh and try again.';
            }
        }

        body.addEventListener('keydown', event => {
            if (!event.target.matches('.section-handle') || cancelDrag) return;
            if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
            event.preventDefault();
            const row = event.target.closest('tr');
            move(row, row.sectionRowIndex + (event.key === 'ArrowUp' ? -1 : 1));
        });

        body.addEventListener('pointerdown', event => {
            const handle = event.target.closest('.section-handle');
            if (!handle || cancelDrag || saving || !event.isPrimary || event.button !== 0) return;

            const row = handle.closest('tr');
            const boxes = Array.from(body.rows, item => item.getBoundingClientRect());
            const from = row.sectionRowIndex;
            const origin = boxes[from];
            const min = boxes[first].top - origin.top;
            const max = boxes.at(-1).bottom - origin.bottom;
            const startY = event.pageY;
            const header = parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop);
            const listTop = boxes[first].top + window.scrollY;
            const listBottom = boxes.at(-1).bottom + window.scrollY;
            let pointerY = event.clientY;
            let frame;

            handle.setPointerCapture(event.pointerId);
            row.classList.add('dragging');

            // Preview the gap without moving the captured handle or changing the row measurements.
            function preview() {
                const offset = Math.max(min, Math.min(max, pointerY + window.scrollY - startY));
                let index = from;
                boxes.forEach((box, i) => {
                    if (i < first || i === from) return;
                    const middle = box.top + box.height / 2;
                    let shift = 0;
                    if (i < from && origin.top + offset < middle) {
                        shift = origin.height;
                        index = Math.min(index, i);
                    } else if (i > from && origin.bottom + offset > middle) {
                        shift = -origin.height;
                        index = i;
                    }
                    body.rows[i].style.translate = `0 ${shift}px`;
                });
                row.style.translate = `0 ${offset}px`;
                return index;
            }

            function update() {
                const y = window.scrollY;
                if (pointerY < header + 32 && listTop < y + header) {
                    window.scrollBy(0, -12);
                } else if (pointerY > window.innerHeight - 32 && listBottom > y + window.innerHeight) {
                    window.scrollBy(0, 12);
                }
                preview();
                frame = y === window.scrollY ? null : requestAnimationFrame(update);
            }

            function finish(drop) {
                cancelAnimationFrame(frame);
                const index = drop ? preview() : from;
                cancelDrag = null;
                handle.onpointermove = handle.onpointerup = handle.onlostpointercapture = null;
                if (handle.hasPointerCapture(event.pointerId)) handle.releasePointerCapture(event.pointerId);
                row.classList.remove('dragging');
                for (const item of body.rows) item.style.translate = '';
                move(row, index);
            }

            cancelDrag = () => finish(false);
            handle.onpointermove = e => {
                if (e.pointerId !== event.pointerId) return;
                pointerY = e.clientY;
                frame ??= requestAnimationFrame(update);
            };
            handle.onpointerup = e => {
                if (e.pointerId !== event.pointerId) return;
                pointerY = e.clientY;
                finish(true);
            };
            handle.onlostpointercapture = cancelDrag;
        });

        document.addEventListener('keydown', event => {
            if (event.key === 'Escape') cancelDrag?.();
        });
    })();
</script>
