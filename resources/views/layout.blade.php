@use('Illuminate\Support\Str')
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Anslet</title>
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
    @yield('content')
</main>
</body>
</html>
