@use('Anslet\Models\Branding')
@php($branding ??= Branding::current())
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ $branding->app_title }}</title>
    @include('anslet::header-script')
    @include('anslet::form-script')
    @include('anslet::stylesheets')
    @stack('head')
</head>
<body>
<header class="bar">
    <div class="brand">
        @include('anslet::logo')
        <span>{{ $branding->app_title }}</span>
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
