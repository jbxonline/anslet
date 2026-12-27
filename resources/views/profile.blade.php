@extends('anslet::layout')

@section('title', 'Support profile')

@section('content')
    @php
        $required = config('anslet.profile.required');
        $displayName = old('display_name', $profile->displayName);
        $handle = old('handle', $profile->handle);
    @endphp
    <div class="section-editor">
        <div class="title">
            <h1>Support profile</h1>
        </div>
        <form class="panel profile-editor" method="post" enctype="multipart/form-data" action="{{ route('anslet.profile.update') }}">
            @csrf
            @method('PUT')
            @if ($sectionId)
                <input type="hidden" name="section" value="{{ $sectionId }}">
            @endif
            @if (session('anslet.profile.saved'))
                <p class="notice" role="status">Profile saved.</p>
            @endif

            <p>Choose how you appear in forums and chats. Your {{ config('app.name') }} profile stays separate.</p>
            <div class="profile-photo">
                @include('anslet::avatar', ['name' => $profile->displayName ?? 'User', 'avatar' => $profile->avatar])
                <div>
                    <label for="avatar">Avatar (optional)</label>
                    <input id="avatar" name="avatar" type="file" accept="image/jpeg,image/png,image/webp,image/gif"
                           aria-describedby="avatar-hint @error('avatar') avatar-error @enderror"
                           @error('avatar') aria-invalid="true" @enderror>
                    <p class="hint" id="avatar-hint">JPG, PNG, WebP or GIF up to 2 MB and 4096 × 4096 pixels.</p>
                    @if ($profile->avatar)
                        <label class="section-active">
                            <input type="checkbox" name="remove_avatar" value="1" @checked(old('remove_avatar'))>
                            Remove avatar
                        </label>
                    @endif
                    @error('avatar') <p class="error" id="avatar-error">{{ $message }}</p> @enderror
                    @error('remove_avatar') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>
            <label for="display_name">Display name{{ $required ? '' : ' (optional)' }}</label>
            <input id="display_name" name="display_name" type="text" maxlength="100" autocomplete="nickname"
                   value="{{ is_string($displayName) ? $displayName : '' }}" @required($required)
                   @error('display_name') aria-invalid="true" aria-describedby="display-name-error" @enderror>
            @error('display_name') <p class="error" id="display-name-error">{{ $message }}</p> @enderror

            <label for="handle">Handle{{ $required ? '' : ' (optional)' }}</label>
            <div class="handle-input">
                <span aria-hidden="true">@</span>
                <input id="handle" name="handle" type="text" maxlength="31" autocapitalize="none" spellcheck="false"
                       value="{{ is_string($handle) ? $handle : '' }}" @required($required)
                       aria-describedby="handle-hint @error('handle') handle-error @enderror"
                       @error('handle') aria-invalid="true" @enderror>
            </div>
            @error('handle') <p class="error" id="handle-error">{{ $message }}</p> @enderror
            <p class="hint" id="handle-hint">Choose a unique handle of up to 30 lowercase letters, numbers or underscores.</p>

            <div class="form-actions">
                <button type="submit">Save profile</button>
            </div>
        </form>
    </div>
    <script>
        (() => {
            const avatar = document.querySelector('.profile-photo .avatar');
            const original = avatar.querySelector('img');
            /** @type {HTMLInputElement} */
            const file = document.getElementById('avatar');
            const remove = document.querySelector('[name="remove_avatar"]');
            /** @type {HTMLInputElement} */
            const name = document.getElementById('display_name');
            const preview = new Image();
            preview.alt = '';

            function refreshPhoto() {
                if (preview.src) URL.revokeObjectURL(preview.src);
                preview.remove();
                const upload = file.files[0];
                if (original) original.hidden = remove.checked || !!upload;
                if (upload && upload.size <= 2097152 && file.accept.split(',').includes(upload.type)) {
                    preview.src = URL.createObjectURL(upload);
                    avatar.append(preview);
                }
            }
            file.addEventListener('change', () => {
                if (remove) remove.checked = false;
                refreshPhoto();
            });
            remove?.addEventListener('change', () => {
                file.value = '';
                refreshPhoto();
            });
            refreshPhoto();

            name.addEventListener('input', () => {
                const words = name.value.trim().split(/\s+/).slice(0, 2);
                avatar.firstChild.textContent = words.map(word => [...word][0]).join('').toUpperCase() || 'U';
            });
            document.getElementById('handle').addEventListener('input', ({target}) => {
                if (target.value.startsWith('@')) target.value = target.value.slice(1);
            });
        })();
    </script>
@endsection
