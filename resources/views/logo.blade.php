@if ($branding->logo_id)
    <img src="{{ route('anslet.branding.logo', $branding->logo_id) }}" alt="">
@endif
<svg width="33" height="33" viewBox="0 0 36 36" fill="currentColor" aria-hidden="true">
    <path d="M1 30 14 5a4.5 4.5 0 0 1 8 0l13 25h-9L18 14l-8 16Z"/>
    <path d="M12 25a3 3 0 0 1 3-3h6a3 3 0 0 1 3 3v1a3 3 0 0 1-3 3h-2l-5 4v-4a3 3 0 0 1-2-3Z"/>
</svg>
