@use('Anslet\Enums\SectionNavigation')
@use('Anslet\Models\Branding')
@use('Anslet\Models\Section')
@use('Anslet\Models\UserSettings')
@use('Anslet\Support\Realtime')
@php
    $branding ??= Branding::current();
    $userTheme ??= UserSettings::themeFor(auth()->user());
    $current = request()->route('section');
    $navigation = $current instanceof Section && !request()->routeIs('anslet.sections.edit', 'anslet.webhooks.*')
        ? $current->navigation : SectionNavigation::Full;
@endphp
<!doctype html>
<html lang="en" data-navigation="{{ $navigation->value }}" data-theme="{{ $userTheme }}">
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
@if ($navigation !== SectionNavigation::Hidden)
    @include('anslet::section-menu', ['collapsed' => $navigation === SectionNavigation::Collapsed])
@endif
@yield('sidebar')

<main id="content" tabindex="-1">
    <div class="wrap">
        @yield('content')
    </div>
</main>
@if ($realtime ?? false)
    @include('anslet::channel.realtime', ['connection' => Realtime::options()])
@endif
</body>
</html>
