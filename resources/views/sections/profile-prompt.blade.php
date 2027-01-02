@use('Anslet\Support\Profile')
@php
    $missing = match (true) {
        filled($profile->handle) => 'a display name',
        filled($profile->displayName) => 'a handle',
        default => 'a display name and a handle',
    };
@endphp
<dialog id="profile-prompt" open aria-labelledby="profile-title" aria-describedby="profile-description">
    <h2 id="profile-title">Complete your profile</h2>
    <p id="profile-description">
        @if ($profile->canInteract())
            Add {{ $missing }} so others can recognise you in {{ $section->name }}.
        @else
            You need {{ $missing }} to participate in {{ $section->name }}.
        @endif
    </p>
    <div class="prompt-actions">
        @if ($profile->canInteract())
            <form method="dialog"><button class="button secondary">Not now</button></form>
        @else
            <a class="button secondary" href="{{ url(config('anslet.header.back_url')) }}">Back to {{ config('app.name') }}</a>
        @endif
        <a class="button" href="{{ Profile::editUrl($section) }}" autofocus>{{ Profile::usesAnslet() ? 'Open personal settings' : 'Go to profile' }}</a>
    </div>
</dialog>
<script>
    (() => {
        /** @type {HTMLDialogElement} */
        const prompt = document.getElementById('profile-prompt');
        if (!prompt.showModal) return;
        prompt.close();
        @if (! $profile->canInteract())
            prompt.addEventListener('cancel', event => event.preventDefault());
        @endif
        prompt.showModal();
    })();
</script>
