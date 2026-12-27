<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Anslet</title>
    @include('anslet::header-script')
    @include('anslet::form-script')
    @include('anslet::stylesheets')
    @stack('head')
</head>
<body>
<header class="bar">
    <div class="brand">
        <svg width="33" height="33" viewBox="0 0 36 36" fill="currentColor" aria-hidden="true">
            <path d="M1 30 14 5a4.5 4.5 0 0 1 8 0l13 25h-9L18 14l-8 16Z"/>
            <path d="M12 25a3 3 0 0 1 3-3h6a3 3 0 0 1 3 3v1a3 3 0 0 1-3 3h-2l-5 4v-4a3 3 0 0 1-2-3Z"/>
        </svg>
        Anslet
    </div>
    @auth
        @include('anslet::account-menu', ['user' => auth()->user()])
    @else
        @if (Route::has('login'))
            <a href="{{ route('login') }}">Sign in</a>
        @endif
    @endauth
</header>

<a class="skip-link" href="#content">Skip to content</a>
@include('anslet::section-menu')
@yield('sidebar')

<main id="content" tabindex="-1">
    <div class="wrap">
        @yield('content')
    </div>
</main>
</body>
</html>
