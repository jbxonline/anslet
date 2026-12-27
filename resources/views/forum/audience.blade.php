<p class="forum-audience">
    @if ($section->forumSettings?->visibility === 'public')
        Public forum · Visible to signed-in users
    @elseif ($section->forumSettings?->visibility === 'private')
        <svg width="15" height="15" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>
        </svg>
        Private forum · {{ $section->forumSettings->roles ? 'Visible to admins and selected roles' : 'Admins only' }}
    @else
        Visible to everyone with access to this forum
    @endif
</p>
