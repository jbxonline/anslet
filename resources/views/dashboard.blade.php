@use('Illuminate\Support\Str')
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard · Anslet</title>
    <style>
        @include('anslet::styles')
    </style>
</head>
<body>
<header>
    <div class="wrap bar">
        <div class="brand">
            <svg width="33" height="33" viewBox="0 0 36 36" fill="currentColor" aria-hidden="true">
                <path d="M1 30 14 5a4.5 4.5 0 0 1 8 0l13 25h-9L18 14l-8 16Z"/>
                <path d="M12 25a3 3 0 0 1 3-3h6a3 3 0 0 1 3 3v1a3 3 0 0 1-3 3h-2l-5 4v-4a3 3 0 0 1-2-3Z"/>
            </svg>
            Anslet
        </div>
        <span class="area">Administration</span>
        @php($identity = auth()->user()->name ?? auth()->user()->email ?? 'Administrator')
        <div class="account">
            <span class="avatar" aria-hidden="true">{{ Str::upper(Str::substr($identity, 0, 1)) }}</span>
            <span>{{ $identity }}</span>
        </div>
    </div>
</header>

<main class="wrap">
    <div class="title">
        <h1>Dashboard</h1>
        <a href="#add-section">+ Add section</a>
    </div>

    <div class="columns">
        <section class="panel" aria-labelledby="sections">
            <div class="panel-head">
                <h2 id="sections">Sections</h2>
                <span class="count">{{ $sections->count() }}</span>
            </div>
            @if (session()->has('anslet.created'))
                <p class="notice" role="status">Added <strong>{{ session('anslet.created') }}</strong>.</p>
            @endif
            @if ($sections->isEmpty())
                <div class="empty">
                    @include('anslet::empty')
                    <h3>No sections yet</h3>
                    <p>Give your first section a name and choose the type of support you want to offer.</p>
                </div>
            @else
                <table>
                    <thead>
                        <tr><th scope="col">Name</th><th scope="col">Type</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($sections as $section)
                        <tr>
                            <td>
                                <div class="section-name">
                                    @include('anslet::icon', ['type' => $section->type])
                                    <span>{{ $section->name }}</span>
                                </div>
                            </td>
                            <td>{{ $section->type->label() }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <form class="panel" id="add-section" method="post" action="{{ route('anslet.sections.store') }}" aria-labelledby="add-title">
            @csrf
            <h2 id="add-title">Add section</h2>
            <label for="name">Section name</label>
            <input id="name" name="name" type="text" required maxlength="100"
                   placeholder="e.g. Getting started" value="{{ is_string(old('name')) ? old('name') : '' }}"
                   @error('name') aria-invalid="true" aria-describedby="name-error" autofocus @enderror>
            @error('name')
                <p class="error" id="name-error">{{ $message }}</p>
            @enderror
            <fieldset @error('type') aria-describedby="type-error" @enderror>
                <legend>Section type</legend>
                @foreach ($types as $type)
                    <label class="choice">
                        @include('anslet::icon', ['type' => $type])
                        {{ $type->label() }}
                        <input type="radio" name="type" required value="{{ $type->value }}" @checked(old('type') === $type->value)>
                    </label>
                @endforeach
                @error('type')
                    <p class="error" id="type-error">{{ $message }}</p>
                @enderror
            </fieldset>
            <button type="submit">
                <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true">
                    <path d="M9 3v12M3 9h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
                Add section
            </button>
        </form>
    </div>
</main>
</body>
</html>
