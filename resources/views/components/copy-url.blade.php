@props(['id', 'label', 'url'])
<div class="copy-url">
    <div>
        <strong>{{ $label }}</strong>
        <button type="button" class="button secondary" aria-live="polite" hidden>Copy URL</button>
    </div>
    <code id="{{ $id }}">{{ $url }}</code>
</div>
<script>
    (() => {
        if (!navigator.clipboard) return;
        const container = document.currentScript.previousElementSibling;
        const button = container.querySelector('button');
        const label = button.textContent;
        button.hidden = false;
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(container.querySelector('code').textContent);
                button.textContent = 'Copied';
            } catch {
                button.textContent = 'Select and copy manually';
            }
            setTimeout(() => button.textContent = label, 2500);
        });
    })();
</script>
