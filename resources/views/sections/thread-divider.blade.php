@use('Anslet\Models\Section')
<div class="thread-divider" role="separator" aria-orientation="vertical" aria-label="Main chat width"
     aria-controls="timeline" data-key="anslet.thread.width.{{ Section::urlPrefix() }}:{{ auth()->id() }}"></div>
<script>
    (() => {
        const divider = document.currentScript.previousElementSibling;
        const layout = divider.parentElement;
        const key = divider.dataset.key;
        let preferred = 58;
        try {
            const saved = Number(localStorage.getItem(key));
            if (saved > 0 && saved < 100) preferred = saved;
        } catch {}

        function resize(percent = preferred) {
            const width = layout.clientWidth;
            if (!divider.offsetWidth || !width) return;
            // Keep both panes readable as the sidebar and window change size.
            const min = Math.ceil(280 * 100 / width);
            const value = Math.max(min, Math.min(100 - min, percent));
            layout.style.setProperty('--chat-width', value + '%');
            divider.setAttribute('aria-valuemin', min);
            divider.setAttribute('aria-valuemax', 100 - min);
            divider.setAttribute('aria-valuenow', Math.round(value));
            return value;
        }

        function remember() {
            try { localStorage.setItem(key, String(preferred)); } catch {}
        }

        divider.tabIndex = 0;
        divider.title = 'Drag to resize or use the left and right arrow keys';
        divider.addEventListener('pointerdown', event => {
            if (event.isPrimary && event.button === 0) divider.setPointerCapture(event.pointerId);
        });
        divider.addEventListener('pointermove', event => {
            if (!divider.hasPointerCapture(event.pointerId)) return;
            const bounds = layout.getBoundingClientRect();
            preferred = resize((event.clientX - bounds.left) / bounds.width * 100) ?? preferred;
        });
        divider.addEventListener('lostpointercapture', remember);
        divider.addEventListener('keydown', event => {
            const current = Number(divider.getAttribute('aria-valuenow'));
            const values = { ArrowLeft: current - 2, ArrowRight: current + 2, Home: 0, End: 100 };
            if (!Object.hasOwn(values, event.key)) return;
            event.preventDefault();
            preferred = resize(values[event.key]) ?? preferred;
            remember();
        });
        let visible = false;
        new ResizeObserver(() => {
            const showing = resize() !== undefined;
            if (showing && !visible) layout.querySelector('.channel-post[aria-current]')?.scrollIntoView({ block: 'nearest' });
            visible = showing;
        }).observe(layout);
    })();
</script>
