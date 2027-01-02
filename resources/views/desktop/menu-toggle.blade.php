@use('Anslet\Models\Section')
<button type="button" id="section-menu-toggle" aria-controls="section-menu" aria-expanded="true" hidden
        data-key="anslet.desktop.menu.{{ Section::urlPrefix() }}:{{ auth()->id() }}" aria-label="Collapse section menu">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <rect x="2" y="3" width="20" height="18" rx="3"/>
        <path d="M9 3v18"/>
        <path class="direction" d="m17 9-3 3 3 3"/>
    </svg>
</button>
<script>
    (() => {
        const root = document.documentElement;
        const button = document.getElementById('section-menu-toggle');
        const key = button.dataset.key;
        function show(collapsed) {
            root.dataset.navigation = collapsed ? 'collapsed' : 'full';
            button.setAttribute('aria-expanded', String(!collapsed));
            const label = collapsed ? 'Expand section menu' : 'Collapse section menu';
            button.setAttribute('title', label);
            button.setAttribute('aria-label', label);
        }
        function restore() {
            try { show(localStorage.getItem(key) === 'collapsed'); } catch { show(false); }
        }
        restore();
        button.hidden = false;
        button.addEventListener('click', () => {
            show(root.dataset.navigation !== 'collapsed');
            try { localStorage.setItem(key, root.dataset.navigation); } catch {}
        });
        window.addEventListener('pageshow', event => {
            if (event.persisted) restore();
        });
    })();
</script>
